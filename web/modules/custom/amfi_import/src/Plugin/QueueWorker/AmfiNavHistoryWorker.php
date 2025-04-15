<?php
// File: src/Plugin/QueueWorker/AmfiNavHistoryWorker.php

namespace Drupal\amfi_import\Plugin\QueueWorker;

use Drupal\Core\Queue\QueueWorkerBase;
use GuzzleHttp\Exception\RequestException;

/**
 * Processes items in the AMFI NAV history import queue.
 *
 * @QueueWorker(
 *   id = "amfi_import.nav_history_import",
 *   title = @Translation("AMFI NAV History Import"),
 * )
 */
class AmfiNavHistoryWorker extends QueueWorkerBase {

  /**
   * {@inheritdoc}
   */
  public function processItem($data) {
    $scheme_code = $data['scheme_code'];
    $client = \Drupal::httpClient();
    $database = \Drupal::database();

    try {
      $response = $client->get("https://api.mfapi.in/mf/$scheme_code", ['timeout' => 10]);
      $json = json_decode($response->getBody(), true);

      if (!empty($json['meta']) && !empty($json['data'])) {
        $category = $json['meta']['scheme_category'] ?? NULL;
        $nav_json = json_encode($json['data']);

        // Insert or update the NAV data in the JSON table.
        $database->merge('amfi_scheme_nav_json')
          ->key(['scheme_code' => $scheme_code])
          ->fields([
            'nav_history' => $nav_json,
            'last_updated' => \Drupal::time()->getCurrentTime(),
          ])
          ->execute();

        // Update the category in amfi_schemes.
        if ($category) {
          $database->update('amfi_schemes')
            ->fields(['scheme_category' => $category])
            ->condition('scheme_code', $scheme_code)
            ->execute();
        }
      }
    }
    catch (RequestException $e) {
      \Drupal::logger('amfi_import')->error("HTTP error for scheme @code: @message", [
        '@code' => $scheme_code,
        '@message' => $e->getMessage(),
      ]);
    }
    catch (\Exception $e) {
      \Drupal::logger('amfi_import')->error("Error processing scheme @code: @message", [
        '@code' => $scheme_code,
        '@message' => $e->getMessage(),
      ]);
    }
  }
}
