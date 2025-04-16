<?php

namespace Drupal\amfi_import\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\RequestStack;

class NavFilterForm extends FormBase {

  protected $request;

  public function __construct(RequestStack $request_stack) {
    $this->request = $request_stack->getCurrentRequest();
  }

  public static function create($container) {
    return new static($container->get('request_stack'));
  }

  public function getFormId() {
    return 'amfi_nav_filter_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['scheme_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Scheme Name'),
      '#default_value' => $this->request->query->get('scheme_name') ?? '',
      '#size' => 40,
      '#autocomplete_route_name' => 'amfi_import.autocomplete_scheme',
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filter'),
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $scheme_name = $form_state->getValue('scheme_name');
    $form_state->setRedirect('amfi_import.nav_history_page', [], ['query' => ['scheme_name' => $scheme_name]]);
  }
}
