<?php

declare(strict_types=1);

namespace Drupal\mutual_fund\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\mutual_fund\MutualFundNAVInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the mutual fund nav entity class.
 *
 * @ContentEntityType(
 *   id = "mutual_fund_nav",
 *   label = @Translation("Mutual Fund NAV"),
 *   label_collection = @Translation("Mutual Fund NAVs"),
 *   label_singular = @Translation("mutual fund nav"),
 *   label_plural = @Translation("mutual fund navs"),
 *   label_count = @PluralTranslation(
 *     singular = "@count mutual fund navs",
 *     plural = "@count mutual fund navs",
 *   ),
 *   handlers = {
 *     "list_builder" = "Drupal\mutual_fund\MutualFundNAVListBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *     "access" = "Drupal\mutual_fund\MutualFundNAVAccessControlHandler",
 *     "form" = {
 *       "add" = "Drupal\mutual_fund\Form\MutualFundNAVForm",
 *       "edit" = "Drupal\mutual_fund\Form\MutualFundNAVForm",
 *       "delete" = "Drupal\Core\Entity\ContentEntityDeleteForm",
 *       "delete-multiple-confirm" = "Drupal\Core\Entity\Form\DeleteMultipleForm",
 *     },
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   base_table = "mutual_fund_nav",
 *   admin_permission = "administer mutual_fund_nav",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "scheme_id",
 *     "uuid" = "uuid",
 *     "owner" = "uid",
 *   },
 *   links = {
 *     "collection" = "/admin/content/nav",
 *     "add-form" = "/nav/add",
 *     "canonical" = "/nav/{mutual_fund_nav}",
 *     "edit-form" = "/nav/{mutual_fund_nav}/edit",
 *     "delete-form" = "/nav/{mutual_fund_nav}/delete",
 *     "delete-multiple-form" = "/admin/content/nav/delete-multiple",
 *   },
 * )
 */
final class MutualFundNAV extends ContentEntityBase implements MutualFundNAVInterface {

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

    $fields['scheme_id'] = BaseFieldDefinition::create('entity_reference')
    ->setLabel(t('Mutual Fund Scheme'))
    ->setSetting('target_type', 'mutual_fund_scheme')
    ->setDisplayOptions('form', [
      'type' => 'entity_autocomplete',
      'weight' => -5,
      'settings' => [
        'target_type' => 'mutual_fund_scheme',
        'handler' => 'default',
      ],
    ])
    ->setDisplayConfigurable('form', TRUE)
    ->setDisplayOptions('view', [
      'label' => 'above',
      'type' => 'entity_reference_label',
      'weight' => -5,
    ])
    ->setDisplayConfigurable('view', TRUE);

    $fields['nav_date'] = BaseFieldDefinition::create('timestamp')
      ->setLabel(t('NAV Date'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'datetime_date',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'datetime_date',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('view', TRUE);

    $fields['nav_value'] = BaseFieldDefinition::create('decimal')
      ->setLabel(t('NAV Value'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 4)
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'number_decimal',
        'weight' => -3,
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

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the mutual fund nav was last edited.'));

    return $fields;
  }

}
