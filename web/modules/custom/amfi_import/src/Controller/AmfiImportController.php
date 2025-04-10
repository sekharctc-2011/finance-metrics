<?php

namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;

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
}

