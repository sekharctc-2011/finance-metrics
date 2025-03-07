<?php

namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;

class AmfiImportController extends ControllerBase {

  public function runImport() {
    \amfi_import_start_batch();
    return batch_process('/admin/reports/status');
  }
}

