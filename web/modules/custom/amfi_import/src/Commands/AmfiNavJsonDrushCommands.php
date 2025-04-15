<?php

namespace Drupal\amfi_import\Commands;

use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Database\Connection;

/**
 * Drush commands for processing NAV JSON import.
 */
final class AmfiNavJsonDrushCommands extends DrushCommands {

  protected QueueFactory $queueFactory;
  protected Connection $database;

  public function __construct(QueueFactory $queueFactory, Connection $database) {
    $this->queueFactory = $queueFactory;
    $this->database = $database;
  }

  #[CLI\Command(name: 'amfi:populate-nav-json-queue', aliases: ['amfi-nav-json-populate'])]
  #[CLI\Usage(name: 'amfi:populate-nav-json-queue', description: 'Populate the queue with schemes for NAV JSON import.')]
  public function populateQueue(): void {
    $queue = $this->queueFactory->get('amfi_import.nav_history_import');

    // Get all scheme codes from amfi_schemes
    $results = $this->database->select('amfi_schemes', 's')
      ->fields('s', ['scheme_code'])
      ->execute()
      ->fetchAllAssoc('scheme_code');

    foreach ($results as $scheme_code => $record) {
      $queue->createItem(['scheme_code' => $scheme_code]);
    }

    $this->output()->writeln(count($results) . ' schemes added to NAV JSON queue.');
  }

  /**
   * Process all NAV JSON queue items.
   *
   * @command amfi:run-nav-json-queue
   * @aliases amfi-nav-json-run
   * @usage amfi:run-nav-json-queue
   *   Process all NAV JSON queue items.
   */
  public function processQueue(): void {
    $queue = $this->queueFactory->get('amfi_import.nav_history_import');

    // Get the total count for progress tracking.
    $total = $this->database->select('queue', 'q')
      ->condition('name', 'amfi_import.nav_history_import')
      ->countQuery()
      ->execute()
      ->fetchField();

    if ($total == 0) {
      $this->output()->writeln("No items in the queue to process.");
      return;
    }

    $this->io()->progressStart($total);

    $processed = 0;
    while ($item = $queue->claimItem()) {
      try {
        /** @var \Drupal\amfi_import\Plugin\QueueWorker\AmfiNavHistoryWorker $worker */
        $worker = \Drupal::service('plugin.manager.queue_worker')->createInstance('amfi_import.nav_history_import');
        $worker->processItem($item->data);
        $queue->deleteItem($item);
      }
      catch (\Exception $e) {
        \Drupal::logger('amfi_import')->error('Queue processing error: ' . $e->getMessage());
        $queue->releaseItem($item);
      }

      $processed++;
      $this->io()->progressAdvance();
    }

    $this->io()->progressFinish();
    $this->output()->writeln("✅ Processed $processed NAV JSON queue items.");
  }
}
