<?php

namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Queue\QueueFactory;
use Symfony\Component\DependencyInjection\ContainerInterface;

class AmfiQueuePopulateController extends ControllerBase {

  protected $queueFactory;

  public function __construct(QueueFactory $queueFactory) {
    $this->queueFactory = $queueFactory;
  }

  public static function create(ContainerInterface $container) {
    return new static($container->get('queue'));
  }

  public function populate() {
    $queue = $this->queueFactory->get('amfi_import.nav_history_import');
    $result = \Drupal::database()->select('amfi_schemes', 's')
      ->fields('s', ['scheme_code'])
      ->execute();

    foreach ($result as $record) {
      $queue->createItem(['scheme_code' => $record->scheme_code]);
    }

    return [
      '#markup' => '✅ Queued all AMFI schemes for NAV import.',
    ];
  }
}
