<?php

declare(strict_types=1);

namespace Drupal\mutual_fund\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\mutual_fund\MutualFundSchemeInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the mutual fund scheme entity class.
 *
 * @ContentEntityType(
 *   id = "mutual_fund_scheme",
 *   label = @Translation("Mutual fund scheme"),
 *   label_collection = @Translation("Mutual fund schemes"),
 *   label_singular = @Translation("mutual fund scheme"),
 *   label_plural = @Translation("mutual fund schemes"),
 *   label_count = @PluralTranslation(
 *     singular = "@count mutual fund schemes",
 *     plural = "@count mutual fund schemes",
 *   ),
 *   handlers = {
 *     "list_builder" = "Drupal\mutual_fund\MutualFundSchemeListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "access" = "Drupal\mutual_fund\MutualFundSchemeAccessControlHandler",
 *     "form" = {
 *       "add" = "Drupal\mutual_fund\Form\MutualFundSchemeForm",
 *       "edit" = "Drupal\mutual_fund\Form\MutualFundSchemeForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 *       "delete-multiple-confirm" = "Drupal\Core\Entity\Form\DeleteMultipleForm",
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   base_table = "mutual_fund_scheme",
 *   admin_permission = "administer mutual_fund_scheme",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "scheme_name",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *   },
 *   links = {
 *     "collection" = "/admin/content/scheme",
 *     "add-form" = "/scheme/add",
 *     "canonical" = "/scheme/{mutual_fund_scheme}",
 *     "edit-form" = "/scheme/{mutual_fund_scheme}/edit",
 *     "delete-form" = "/scheme/{mutual_fund_scheme}/delete",
 *     "delete-multiple-form" = "/admin/content/scheme/delete-multiple",
 *   },
 * )
 */
final class MutualFundScheme extends ContentEntityBase implements MutualFundSchemeInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    if (!$this->getOwnerId()) {
      // If no owner has been set explicitly, make the anonymous user the owner.
      $this->setOwnerId(0);
    }
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {

    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['id'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('ID'))
      ->setReadOnly(TRUE);

    $fields['scheme_code'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Scheme Code'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'number_integer',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['scheme_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Scheme Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'string',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['fund_house_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Fund House'))
      ->setSetting('target_type', 'mutual_fund_house')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'entity_reference',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['scheme_category'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Scheme Category'))
      ->setRequired(FALSE)
      ->setSetting('allowed_values', [
        'Equity' => 'Equity',
        'Debt' => 'Debt',
        'Hybrid' => 'Hybrid',
        'Others' => 'Others',
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'list_default',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('view', TRUE);

    foreach (['equity', 'debt', 'other', 'large_cap', 'mid_cap', 'small_cap'] as $type) {
      $fields["{$type}_allocation"] = BaseFieldDefinition::create('decimal')
        ->setLabel(t(ucwords(str_replace('_', ' ', "{$type} Allocation (%)"))))
        ->setSetting('precision', 5)
        ->setSetting('scale', 2)
        ->setDisplayOptions('form', [
          'type' => 'number',
          'weight' => -2,
        ])
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayOptions('view', [
          'label' => 'hidden',
          'type' => 'number_decimal',
          'weight' => -2,
        ])
        ->setDisplayConfigurable('view', TRUE);
    }

    $fields['fund_managers'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Fund Managers'))
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setCardinality(-1) // Allow multiple fund managers
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -1,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'autocomplete_type' => 'tags',
          'placeholder' => t('Select fund managers...'),
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'entity_reference',
        'weight' => -1,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Status'))
      ->setDefaultValue(TRUE)
      ->setSetting('on_label', 'Enabled')
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'settings' => [
          'display_label' => FALSE,
        ],
        'weight' => 30,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'type' => 'boolean',
        'label' => 'above',
        'weight' => 30,
        'settings' => [
          'format' => 'enabled-disabled',
        ],
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['description'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Description'))
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => 10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'type' => 'text_default',
        'label' => 'above',
        'weight' => 10,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Author'))
      ->setSetting('target_type', 'user')
      ->setDefaultValueCallback(self::class . '::getDefaultEntityOwner')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 60,
          'placeholder' => '',
        ],
        'weight' => 15,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'author',
        'weight' => 15,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Authored on'))
      ->setDescription(t('The time that the mutual fund scheme was created.'))
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'timestamp',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'datetime_timestamp',
        'weight' => 20,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the mutual fund scheme was last edited.'));

    return $fields;
  }

}
