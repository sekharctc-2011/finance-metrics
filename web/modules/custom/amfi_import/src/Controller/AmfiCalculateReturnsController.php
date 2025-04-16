<?php


namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;

class AmfiCalculateReturnsController extends ControllerBase
{

  /**
   * Triggers the returns calculation batch process.
   */
  public function run()
  {
    // Start the batch process.
    \Drupal::messenger()->addMessage('Starting returns calculation...');
    amfi_import_start_returns_batch();
    return batch_process('/admin/reports/status');
  }

}
