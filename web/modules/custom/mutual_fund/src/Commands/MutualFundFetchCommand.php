<?php

namespace Drupal\mutual_fund\Commands;

use Drush\Commands\DrushCommands;
use GuzzleHttp\ClientInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Ramsey\Uuid\Uuid;

/**
 * Drush command to fetch mutual fund scheme and NAV data.
 */
class MutualFundFetchCommand extends DrushCommands {

  protected $httpClient;
  protected $database;
  protected $loggerChannelFactory;

  public function __construct(ClientInterface $http_client,
                              Connection $database,
                              LoggerChannelFactoryInterface $logger_factory) {
    $this->httpClient = $http_client;
    $this->database = $database;
    $this->loggerChannelFactory = $logger_factory;
  }

  /**
   * Fetch and store mutual fund schemes and NAV data.
   *
   * @command mutual_fund:fetch-data
   * @aliases mf-fetch
   * @usage mutual_fund:fetch-data
   */
  public function fetchData() {
    $this->loggerChannelFactory->get('mutual_fund')->info('Mutual fund data import start');
    try {
      $scheme_url = 'https://api.mfapi.in/mf';
      $response = $this->httpClient->request('GET', $scheme_url, ['timeout' => 10]);
      $schemes = json_decode($response->getBody(), TRUE);

      if (!$schemes) {
        $this->logger()->warning('No scheme data received.');
        return;
      }

      $this->storeSchemes($schemes);
    } catch (\Exception $e) {
      $this->logger()->error('Error fetching scheme data: ' . $e->getMessage());
      $this->loggerChannelFactory->get('mutual_fund')->error($e->getMessage());
    }
  }

  /**
   * Stores schemes in the mutual_fund_scheme table.
   */
  private function storeSchemes(array $schemes) {
    $existing_schemes = $this->database->select('mutual_fund_scheme', 'mfs')
      ->fields('mfs', ['scheme_code'])
      ->execute()
      ->fetchCol();

    $batch_insert = [];
    foreach ($schemes as $scheme) {
      // Generate UUID for the entity
      $uuid = Uuid::uuid4()->toString();
      if (!in_array($scheme['schemeCode'], $existing_schemes)) {
        $batch_insert[] = [
          'uuid' => $uuid,
          'scheme_code' => $scheme['schemeCode'],
          'scheme_name' => $scheme['schemeName'],
          'created' => time(),
          'changed' => time(),
          'status' => 1,
          'uid' => 0,
        ];
      }
    }

    if (!empty($batch_insert)) {
      $query = $this->database->insert('mutual_fund_scheme')
        ->fields(['uuid', 'scheme_code', 'scheme_name', 'created', 'changed', 'status', 'uid']);
      foreach ($batch_insert as $record) {
        $query->values($record);
      }
      $query->execute();
    }

    $this->logger()->info('Fetched ' . count($schemes) . ' schemes.');
    $this->output()->writeln("✅ Saved " . count($schemes) . " schemes ");
    $this->fetchNavData($schemes);
  }

  /**
   * Fetch NAV data for each scheme.
   */
  private function fetchNavData(array $schemes) {
    foreach ($schemes as $scheme) {
      try {
        $nav_url = 'https://api.mfapi.in/mf/' . $scheme['schemeCode'];
        $response = $this->httpClient->request('GET', $nav_url, ['timeout' => 10]);
        $nav_data = json_decode($response->getBody(), TRUE);

        if (!isset($nav_data['data'])) {
          continue;
        }
        // $this->output()->writeln("<info>Error: " . print_r($nav_data['data']) . "</info>");

        $this->storeNavData($scheme['schemeCode'], $nav_data['data']);

        // Sleep to avoid hitting API limits.
        sleep(2);

      } catch (\Exception $e) {
        $this->logger()->error('Error fetching NAV data for scheme ' . $scheme['schemeCode'] . ': ' . $e->getMessage());
        $schemeCode = $scheme['schemeCode'];
        $this->output()->writeln("❌ Failed to fetch NAV for Scheme Code: $schemeCode. Error: " . $e->getMessage());
      }
    }
  }

  /**
   * Store NAV data efficiently using batch processing.
   */
  private function storeNavData(int $scheme_code, array $nav_data) {
    $existing_nav_dates = $this->database->select('mutual_fund_nav', 'mfn')
      ->fields('mfn', ['nav_date'])
      ->condition('scheme_code', $scheme_code)
      ->execute()
      ->fetchCol();

    $batch_insert = [];
    foreach ($nav_data as $nav) {
      // Generate UUID for the entity
      $uuid = Uuid::uuid4()->toString();
      $nav_date = strtotime($nav['date']);
      if (!in_array($nav_date, $existing_nav_dates)) {
        $batch_insert[] = [
          'uuid' => $uuid,
          'scheme_code' => $scheme_code,
          'nav_date' => $nav_date,
          'nav_value' => $nav['nav'],
          'changed' => time(),
          'status' => 1,
          'uid' => 0,
        ];
      }
    }

    if (!empty($batch_insert)) {
      $query = $this->database->insert('mutual_fund_nav')
        ->fields(['uuid', 'scheme_code', 'nav_date', 'nav_value', 'changed', 'status', 'uid']);

      foreach ($batch_insert as $record) {
        $query->values($record);
      }
      $query->execute();
    }

    // $this->logger()->info('NAV data updated for scheme: ' . $scheme_code);
    $this->output()->writeln("✅ NAV data updated for scheme " . $scheme_code . " schemes ");
  }
}
