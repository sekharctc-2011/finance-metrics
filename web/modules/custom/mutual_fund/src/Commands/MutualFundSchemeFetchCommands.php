<?php

namespace Drupal\mutual_fund\Commands;

use Drush\Commands\DrushCommands;
use GuzzleHttp\Client;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\mutual_fund\Entity\MutualFundScheme;

/**
 * A Drush command to fetch and store mutual fund schemes.
 */
class MutualFundSchemeFetchCommands extends DrushCommands {

  /**
   * The HTTP client service.
   *
   * @var \GuzzleHttp\Client
   */
  private $httpClient;

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  private $entityTypeManager;

  /**
   * Logger service.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  private $loggerChannelFactory;

  /**
   * Constructs a new MutualFundSchemeFetchCommands object.
   *
   * @param \GuzzleHttp\Client $http_client
   *   The HTTP client service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager service.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface
   *   The logger service.
   */
  public function __construct(Client $http_client,
                              EntityTypeManagerInterface $entity_type_manager,
                              LoggerChannelFactoryInterface $loggerChannelFactory) {
    $this->httpClient = $http_client;
    $this->entityTypeManager = $entity_type_manager;
    $this->loggerChannelFactory = $loggerChannelFactory;
  }

  /**
   * Fetches and stores mutual fund scheme data.
   *
   * @command mutual-fund:fetch-schemes
   * @aliases mf-fetch
   * @usage mutual-fund:fetch-schemes
   *   Fetches mutual fund schemes and saves them in the database.
   */
  public function fetchMutualFundSchemes() {
    // 1. Log the start of the script.
    $this->loggerChannelFactory->get('mutual_fund')->info('Locator data import batch operations start');
    $url = 'https://api.mfapi.in/mf';

    try {
      // Fetch data from API.
      $response = $this->httpClient->request('GET', $url, ['timeout' => 10]);
      $data = json_decode($response->getBody(), TRUE);

      if (!is_array($data)) {
        $this->logger()->error('Invalid response from API.');
        $this->output()->writeln("<error>No data received from API.</error>");
        return;
      }

      $count = 0;
      $storage = $this->entityTypeManager->getStorage('mutual_fund_scheme');

      foreach ($data as $scheme) {
        if (!isset($scheme['schemeCode'], $scheme['schemeName'])) {
          continue;
        }

        // Check if scheme already exists.
        $existing_schemes = $storage->loadByProperties(['scheme_code' => $scheme['schemeCode']]);
        if (!empty($existing_schemes)) {
          continue;
        }

        // Create and save the entity.
        $mutual_fund_scheme = $storage->create([
          'scheme_code' => $scheme['schemeCode'],
          'scheme_name' => $scheme['schemeName'],
        ]);
        $mutual_fund_scheme->save();
        $count++;
        $this->output()->writeln("Importing Scheme: <info>{$scheme['schemeCode']} - {$scheme['schemeName']}</info>");
      }

      $this->logger()->info("Successfully added {$count} new schemes.");

    } catch (\Exception $e) {
      $this->logger()->error("Error fetching data: " . $e->getMessage());
      $this->output()->writeln("<error>Error: " . $e->getMessage() . "</error>");
    }
  }
}
