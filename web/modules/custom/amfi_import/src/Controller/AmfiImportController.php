<?php

namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Batch\BatchBuilder;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\Logger\RfcLogLevel;
use Drupal\node\Entity\Node;
use Drupal\Core\Database\Connection;
use Drupal\Component\Serialization\Json;
use Symfony\Component\HttpFoundation\RedirectResponse;

class AmfiImportController extends ControllerBase {

  public function runImport() {
    \amfi_import_start_batch();
    return batch_process('/admin/reports/status');
  }

  /**
   * @Route(
   *   "/admin/amfi/import/historical-nav",
   *   name="amfi_import_historical_nav"
   * )
   */
  public function importHistoricalNav() {
    \amfi_import_historical_nav_batch();

    // Redirect to admin page while batch runs.
    return batch_process('/admin');
  }

/**
 *
 * Import the schemes to nodes.
 */
  /**
   * Starts the AMFI import batch.
   */
  public function start(): RedirectResponse {
    $entity_type_manager = \Drupal::service('entity_type.manager');
    $node_storage = $entity_type_manager->getStorage('node');

    // Step 1: Safely delete all existing mf_scheme nodes in chunks.
    $nids = $node_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'mf_scheme')
      ->execute();

    if (!empty($nids)) {
      $chunks = array_chunk($nids, 500); // adjust chunk size if needed
      foreach ($chunks as $chunk) {
        $nodes = $node_storage->loadMultiple($chunk);
        $node_storage->delete($nodes);
      }
      \Drupal::logger('amfi_import')->notice('Deleted @count existing mf_scheme nodes in chunks.', ['@count' => count($nids)]);
    }

    // Step 2: Fetch AMFI data.
    $url = 'https://www.amfiindia.com/spages/NAVAll.txt';
    $data = @file_get_contents($url);

    if (!$data) {
      \Drupal::logger('amfi_import')->error('Failed to fetch NAVAll.txt from AMFI.');
      $this->messenger()->addError('Failed to fetch AMFI data.');
      return new RedirectResponse('/admin/content');
    }

    // Step 3: Parse data.
    $lines = explode("\n", $data);
    $current_fund_house = '';
    $records = [];

    foreach ($lines as $line) {
      $parts = explode(';', $line);

      if (count($parts) === 1 && trim($line)) {
        $current_fund_house = trim($line);
      }
      elseif (count($parts) >= 5 && is_numeric($parts[0])) {
        $scheme_name = trim($parts[3]);

        // Only include schemes that contain "direct" in any casing
        if (stripos($scheme_name, 'direct') !== FALSE) {
          $records[] = [
            'scheme_code' => (int)$parts[0],
            'scheme_category' => trim($parts[1]),
            'isin_div_payout' => trim($parts[2]),
            'scheme_name' => trim($parts[3]),
            'nav' => is_numeric($parts[4]) ? (float)$parts[4] : NULL,
            'date' => trim($parts[5]),
            'fund_house' => $current_fund_house,
          ];
        }
      }
    }

    // Step 4: Setup batch.
    $chunks = array_chunk($records, 100);

    $batch = (new BatchBuilder())
      ->setTitle($this->t('Importing AMFI Scheme Data'))
      ->setInitMessage($this->t('Starting import...'))
      ->setProgressMessage($this->t('Processing @current of @total'))
      ->setErrorMessage($this->t('The AMFI import encountered an error.'))
      ->setFinishCallback([static::class, 'importFinished']);

    foreach ($chunks as $chunk) {
      $batch->addOperation([static::class, 'processChunk'], [$chunk]);
    }

    batch_set($batch->toArray());
    return batch_process('/admin/content');
  }

  /**
   * Batch operation: Process a chunk of AMFI records.
   */
  public static function processChunk(array $chunk, array &$context): void {
    foreach ($chunk as $item) {
      try {
        $title = Unicode::truncate($item['scheme_name'], 200, TRUE, TRUE);

        $node = Node::create([
          'type' => 'mf_scheme',
          'title' => $title,
          'field_fund_house' => $item['fund_house'],
          'field_nav' => $item['nav'],
          'field_scheme_category' => $item['scheme_category'],
          'field_scheme_code' => $item['scheme_code'],
          'field_scheme_name' => $item['scheme_name'],
        ]);
        $node->save();
      }
      catch (\Throwable $e) {
        \Drupal::logger('amfi_import')->log(RfcLogLevel::ERROR,
          'Error importing scheme @code: @message',
          [
            '@code' => $item['scheme_code'],
            '@message' => $e->getMessage(),
          ]);
      }
    }
  }

  /**
   * Callback when batch import is finished.
   */
  public static function importFinished($success, $results, $operations): void {
    if ($success) {
      \Drupal::messenger()->addStatus(t('AMFI data import completed successfully.'));
    }
    else {
      \Drupal::messenger()->addError(t('AMFI data import encountered errors.'));
    }
  }

  /**
   * Import the nav_data & create nodes.
   */
  public function importNavHistory(): RedirectResponse {
    $database = \Drupal::database();
    $scheme_codes = [];

    // Direct DB query for high-performance code extraction.
    $result = $database->select('node__field_scheme_code', 'fsc')
      ->fields('fsc', ['field_scheme_code_value'])
      ->condition('bundle', 'mf_scheme')
      ->execute();

    $chunk_size = 100;
    $current_chunk = [];

    foreach ($result as $record) {
      $current_chunk[] = $record->field_scheme_code_value;

      if (count($current_chunk) >= $chunk_size) {
        $scheme_codes[] = $current_chunk;
        $current_chunk = [];
      }
    }

    // Add any remaining codes.
    if (!empty($current_chunk)) {
      $scheme_codes[] = $current_chunk;
    }

    // Build batch.
    $batch = (new BatchBuilder())
      ->setTitle(t('Importing NAV History'))
      ->setInitMessage(t('Starting NAV import...'))
      ->setProgressMessage(t('Importing NAV for @current of @total schemes'))
      ->setErrorMessage(t('An error occurred during NAV import.'))
      ->setFinishCallback([static::class, 'navImportFinished']);

    foreach ($scheme_codes as $chunk) {
      $batch->addOperation([static::class, 'amfi_import_process_nav_chunk'], [$chunk]);
    }

    batch_set($batch->toArray());
    return batch_process('/admin/content');
  }

  /**
   * Batch operation to import NAV history and update scheme category.
   */
  public static function amfi_import_process_nav_chunk(array $scheme_codes, array &$context): void {
    $logger = \Drupal::logger('amfi_import');
    $node_storage = \Drupal::entityTypeManager()->getStorage('node');

    foreach ($scheme_codes as $code) {
      try {
        sleep(1); // optional delay for rate limiting

        $url = 'https://api.mfapi.in/mf/' . $code;
        $response = @file_get_contents($url);
        $data = Json::decode($response);

        if (!isset($data['data'])) {
          $logger->warning("No NAV data for scheme $code.");
          continue;
        }

        // Prepare nav history
        $nav_data = [];
        foreach ($data['data'] as $entry) {
          $timestamp = strtotime($entry['date']);
          $nav_data[] = [
            'date' => date('Y-m-d', $timestamp),
            'nav' => floatval($entry['nav']),
          ];
        }

        // Save NAV node
        $nav_node = Node::create([
          'type' => 'mf_nav',
          'title' => "NAV for $code",
          'field_nav_history' => Json::encode($nav_data),
          'field_scheme_code' => $code,
        ]);
        $nav_node->save();

        // Update category in existing mf_scheme node
        if (!empty($data['meta']['scheme_category'])) {
          $scheme_nodes = $node_storage->loadByProperties([
            'type' => 'mf_scheme',
            'field_scheme_code' => $code,
          ]);
          if ($scheme = reset($scheme_nodes)) {
            $scheme->set('field_scheme_category', $data['meta']['scheme_category']);
            $scheme->save();
          }
        }

      } catch (\Throwable $e) {
        $logger->error("Error processing scheme $code: " . $e->getMessage());
      }
    }
  }

  /**
   * Callback when batch import is finished.
   */
  public static function navImportFinished($success, $results, $operations): void {
    if ($success) {
      \Drupal::messenger()->addStatus(t('MFAPI data import completed successfully.'));
    }
    else {
      \Drupal::messenger()->addError(t('MFAPI data import encountered errors.'));
    }
  }

}

