<?php

declare(strict_types=1);

namespace Drupal\mutual_fund;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface defining a mutual fund nav entity type.
 */
interface MutualFundNAVInterface extends ContentEntityInterface, EntityOwnerInterface, EntityChangedInterface {

}
