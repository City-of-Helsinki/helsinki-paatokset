<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\migrate\process;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Determines the publication status of a decision.
 *
 * Ahjo may provide a decision before its PDF or content is available. Such
 * decisions are unpublished, and published once Ahjo provides the missing
 * data. Decisions flagged for mass removal are never published.
 *
 * Available configuration keys:
 * - source: Array of PDF file URI, content, motion, organization ID, section,
 *   meeting date and decision date fields. Must be in this order.
 *
 * Example:
 *
 * @code
 *  process:
 *    status:
 *      plugin: ahjo_decision_status
 *      source:
 *        - pdf_file_uri
 *        - content
 *        - motion
 *        - organization_id
 *        - section
 *        - meeting_date
 *        - decision_date
 * @endcode
 */
#[MigrateProcess('ahjo_decision_status', handle_multiples: TRUE)]
final class DecisionStatus extends ProcessPluginBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a new instance.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): int {
    [
      $file_uri,
      $content,
      $motion,
      $organization_id,
      $section,
      $meeting_date,
      $decision_date,
    ] = (is_array($value) ? array_values($value) : []) + array_fill(0, 7, NULL);

    if (empty($file_uri) || (empty($content) && empty($motion))) {
      return 0;
    }

    if ($this->isDisallowed($organization_id, $section, [$meeting_date, $decision_date])) {
      return 0;
    }

    return 1;
  }

  /**
   * Checks if the decision is flagged for mass removal.
   *
   * The ahjo-proxy:check-disallowed-decisions command unpublishes these
   * based on the meeting date. Check the decision date too, in case the
   * dates are in different years.
   *
   * @param mixed $organization_id
   *   Organization ID.
   * @param mixed $section
   *   Decision section.
   * @param array<mixed> $dates
   *   Dates of the decision.
   *
   * @return bool
   *   TRUE if the decision is disallowed.
   */
  private function isDisallowed(mixed $organization_id, mixed $section, array $dates): bool {
    if (!is_string($organization_id) || $organization_id === '' || !is_scalar($section) || (string) $section === '') {
      return FALSE;
    }

    /** @var \Drupal\paatokset_ahjo_api\DisallowedDecisionsStorageManager $storage */
    $storage = $this->entityTypeManager->getStorage('disallowed_decisions');

    foreach ($dates as $date) {
      if (!is_string($date) || ($timestamp = strtotime($date)) === FALSE) {
        continue;
      }
      if ($storage->checkIfDisallowed($organization_id, date('Y', $timestamp), (string) $section)) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
