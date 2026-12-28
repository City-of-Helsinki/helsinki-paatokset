<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\QueueWorker;

use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\paatokset_ahjo_api\Queue\AhjoQueueWorkerBase;

/**
 * Imports motions for meetings that have been updated.
 */
#[QueueWorker(id: 'ahjo_api_motion_queue', title: new TranslatableMarkup('Ahjo Motion Queue Worker'))]
class AhjoMotionQueueWorker extends AhjoQueueWorkerBase {

  /**
   * {@inheritDoc}
   */
  public function getMaxRetryTime(): int {
    // Use shorter retry time, same as in callback queue.
    return (int) (new \DateTime('NOW - 3 HOURS'))->format('U');
  }

}
