<?php

namespace Drupal\amfi_import\Controller;

use Drupal\Core\Controller\ControllerBase;
use Symfony\Component\HttpFoundation\Request;
use Drupal\amfi_import\Form\NavFilterForm;
use Drupal\Core\Render\Markup;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\Core\Pager\PagerManagerInterface;
use Drupal\Core\Pager\PagerParameters;
use Symfony\Component\HttpFoundation\JsonResponse;

class NavHistoryPaginatedController extends ControllerBase {

  public function navHistory(Request $request) {
    $build = [];

    $form = \Drupal::formBuilder()->getForm(NavFilterForm::class);
    $build['form'] = $form;

    $scheme_name = $request->query->get('scheme_name');

    if ($scheme_name) {
      $conn = \Drupal::database();
      $scheme = $conn->select('amfi_schemes', 's')
        ->fields('s', ['scheme_code', 'scheme_name'])
        ->condition('scheme_name', '%' . $conn->escapeLike($scheme_name) . '%', 'LIKE')
        ->range(0, 1)
        ->execute()
        ->fetchAssoc();

      if ($scheme) {
        $nav_data = $conn->select('amfi_scheme_nav_json', 'n')
          ->fields('n', ['nav_history'])
          ->condition('scheme_code', $scheme['scheme_code'])
          ->execute()
          ->fetchField();

        if ($nav_data) {
          $history = json_decode($nav_data, TRUE);

          // Sort latest first
          usort($history, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
          });

          $limit = 50;
          $page = \Drupal::service('pager.manager')->createPager(count($history), $limit)->getCurrentPage();
          $offset = $page * $limit;
          $chunk = array_slice($history, $offset, $limit);

          $rows = [];
          foreach ($chunk as $entry) {
            $rows[] = [
              'data' => [$entry['date'], $entry['nav']],
            ];
          }

          $build['table'] = [
            '#type' => 'table',
            '#header' => ['Date', 'NAV'],
            '#rows' => $rows,
            '#empty' => $this->t('No NAV data available.'),
          ];

          $build['pager'] = [
            '#type' => 'pager',
          ];
        }
        else {
          $build['message'] = ['#markup' => Markup::create('<p>No NAV data available for this scheme.</p>')];
        }
      }
      else {
        $build['message'] = ['#markup' => Markup::create('<p>No matching scheme found.</p>')];
      }
    }

    return $build;
  }

  /**
   * Autocomplete codes.
   *
   * @return JsonResponse
   */
  public function autocomplete(Request $request) {
    $results = [];
    $input = $request->query->get('q');
    $database = \Drupal::database();

    $query = $database->select('amfi_schemes', 's')
      ->fields('s', ['scheme_name'])
      ->condition('scheme_name', '%' . $database->escapeLike($input) . '%', 'LIKE')
      ->range(0, 10);
    $names = $query->execute()->fetchCol();

    foreach ($names as $name) {
      $results[] = ['value' => $name, 'label' => $name];
    }

    return new JsonResponse($results);
  }
}
