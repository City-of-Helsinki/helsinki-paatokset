<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\AhjoAdmin\Form;

use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\paatokset_ahjo_api\Entity\AhjoUpdatableInterface;
use Drupal\paatokset_ahjo_api\Entity\Decision;
use Drupal\paatokset_ahjo_api\Entity\Meeting;
use Drupal\paatokset_ahjo_api\Queue\AhjoQueue;
use Drupal\paatokset_ahjo_api\Queue\AhjoQueueManager;
use Drupal\paatokset_ahjo_proxy\AhjoProxy;

/**
 * Allows users to trigger ahjo migrations from Drupal UI.
 */
class UpdateForm extends FormBase {

  use AutowireTrait;

  /**
   * Constructs a new instance.
   */
  public function __construct(
    protected readonly AhjoProxy $ahjoProxy,
    protected readonly AhjoQueueManager $queueManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'ahjo_update_form';
  }

  /**
   * {@inheritDoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $node = $this->getRouteMatch()->getParameter('node');

    if (!$node instanceof AhjoUpdatableInterface) {
      throw new \InvalidArgumentException('Cannot update given entity');
    }

    $type = $node::getAhjoEndpoint();
    $id = $node->getAhjoId();

    // Undecided motions are imported from the agenda of the meeting.
    if ($node instanceof Decision && !$node->isDecision() && $meetingId = $node->get('field_meeting_id')->getString()) {
      $type = Meeting::getAhjoEndpoint();
      $id = $meetingId;
    }

    $form['type'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Type'),
      '#default_value' => $type,
      '#disabled' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('ID'),
      '#default_value' => $id,
      '#disabled' => TRUE,
    ];

    $form['actions']['#type'] = 'actions';
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Update'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritDoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $type = $form_state->getValue('type');
    $status = $this->update($type, $form_state->getValue('id'));

    if ($status === MigrationInterface::RESULT_COMPLETED) {
      $this->messenger()->addStatus($this->t('Entity updated'));

      if ($type === Meeting::getAhjoEndpoint()) {
        $this->messenger()->addStatus($this->t('Motions are updated in the background.'));
      }
    }
    else {
      $this->messenger()->addError($this->t('Entity update failed with status %status', ['%status' => $status]));
    }
  }

  /**
   * Updates a single entity from Ahjo.
   *
   * @return int
   *   Migration status, or 0 if Ahjo did not return any data.
   */
  private function update(string $type, string $id): int {
    $this->ahjoProxy->invalidateCacheForProxy($type, $id);
    $status = $this->ahjoProxy->migrateSingleEntity($type, $id);

    // Import motions after the meeting has been updated.
    if ($type === Meeting::getAhjoEndpoint() && $status === MigrationInterface::RESULT_COMPLETED) {
      $this->queueManager->addItemToAhjoQueue(AhjoQueue::MotionQueue, strtoupper($id), 'ahjo_motions');
    }

    return $status;
  }

}
