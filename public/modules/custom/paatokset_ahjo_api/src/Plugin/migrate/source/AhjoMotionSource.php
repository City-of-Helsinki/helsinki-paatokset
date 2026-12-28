<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\migrate\source;

use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\migrate\Attribute\MigrateSource;
use Drupal\migrate\Row;
use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyException;
use Drupal\paatokset_ahjo_api\Decisions\DecisionParser;
use Drupal\paatokset_ahjo_api\Entity\Decision;
use Drupal\paatokset_ahjo_api\Entity\Meeting;

/**
 * Source plugin for retrieving motions from Ahjo proxy.
 *
 * Motions are agenda items of meetings that do not have minutes yet. The
 * agendas are read from meeting nodes, so meetings must be imported first.
 *
 * @code
 *  source:
 *    plugin: ahjo_api_motions
 *    after: '-1 week'    # Start date (defaults to '-1 week')
 *    before: '+1 week'   # End date (no limit by default)
 * @endcode
 *
 * Example (ID list mode):
 *
 * @code
 *  source:
 *    plugin: ahjo_api_motions
 *    idlist:             # List of specific meeting IDs
 *      - 'U540202024'
 * @endcode
 */
#[MigrateSource(id: 'ahjo_api_motions')]
final class AhjoMotionSource extends AhjoSourceBase {

  private const array LANGUAGES = ['fi', 'sv'];

  /**
   * Number of meetings or agenda documents to process at a time.
   */
  private const int CHUNK_SIZE = 10;

  /**
   * IDs of motions that could not be fetched.
   *
   * @var string[]
   */
  protected array $failed = [];

  /**
   * IDs of existing nodes, keyed by native ID.
   *
   * The iterator can be in the next chunk when a row is prepared, so
   * the IDs are kept until they are used.
   *
   * @var array<string, int|string>
   */
  protected array $existingIds = [];

  /**
   * {@inheritDoc}
   *
   * @return array<string, string>
   *   Source fields.
   */
  public function fields(): array {
    return [
      'native_id' => 'Native ID',
      'series_id' => 'Version series ID',
      'nid' => 'ID of the existing node',
      'title' => 'Title',
      'language' => 'Language',
      'motion' => 'Motion HTML',
      'record' => 'Motion document (JSON string)',
      'attachments' => 'Attachments (array of JSON strings)',
      'decision_history' => 'Decision history HTML',
      'decision_history_pdf' => 'Decision history document (JSON string)',
      'case_id' => 'Case ID',
      'classification_code' => 'Classification code',
      'decision_date' => 'Document issue date (UTC)',
      'meeting_id' => 'Meeting ID',
      'meeting_date' => 'Meeting date (UTC)',
      'meeting_number' => 'Meeting sequence number',
      'organization_id' => 'Organization ID',
      'organization_name' => 'Organization name',
      'unique_id' => 'ID shared by translations of the motion',
    ];
  }

  /**
   * {@inheritDoc}
   *
   * @return array<string, array<string, string>>
   *   Source ID definition.
   */
  public function getIds(): array {
    return [
      'native_id' => [
        'type' => 'string',
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function prepareRow(Row $row): bool {
    $result = parent::prepareRow($row);

    // Set after the parent has calculated the row hash. Otherwise, all
    // motions would change when they are seen for the second time.
    $nativeId = $row->getSourceProperty('native_id');
    $row->setSourceProperty('nid', $this->existingIds[$nativeId] ?? NULL);
    unset($this->existingIds[$nativeId]);

    return $result;
  }

  /**
   * {@inheritDoc}
   */
  public function next(): void {
    parent::next();

    // Fail the migration if something could not be fetched, so the meeting is
    // retried. This cannot be done in the iterator: the source plugin reads one
    // row ahead, so the last row would be lost.
    if (!$this->valid() && $this->failed) {
      $failed = implode(', ', $this->failed);
      $this->failed = [];

      throw new \RuntimeException("Failed to fetch motions: $failed");
    }
  }

  /**
   * {@inheritDoc}
   */
  protected function initializeIterator(): \Iterator {
    $storage = $this->entityTypeManager->getStorage('node');

    // Agendas are large. Load meetings in small chunks to save memory.
    foreach (array_chunk($this->queryMeetings(), self::CHUNK_SIZE) as $nids) {
      foreach ($storage->loadMultiple($nids) as $meeting) {
        if ($meeting instanceof Meeting) {
          yield from $this->fetchMotions($meeting);
        }
      }

      $storage->resetCache($nids);
    }
  }

  /**
   * Fetches motions for a meeting.
   *
   * @return \Generator<array<string, mixed>>
   *   Generator yielding motion data arrays.
   */
  private function fetchMotions(Meeting $meeting): \Generator {
    $meetingId = $meeting->getAhjoId();

    $this->logger->info('Fetching motions for meeting @id', ['@id' => $meetingId]);

    $documents = array_filter(
      $meeting->getAgendaDocuments(),
      static fn (\stdClass $document) => in_array($document->Language ?? NULL, self::LANGUAGES, TRUE),
    );

    foreach (array_chunk($documents, self::CHUNK_SIZE) as $chunk) {
      $seriesIds = [];
      foreach ($chunk as $document) {
        $seriesIds[$document->NativeId] = $document->VersionSeriesId ?? NULL;
      }

      $nodes = $this->findNodes($seriesIds);

      foreach ($chunk as $document) {
        $node = $nodes[$document->NativeId] ?? NULL;

        // Never overwrite decisions with motions.
        if ($node?->isDecision()) {
          continue;
        }

        try {
          $motion = $this->fetchMotion($meeting, $document);
        }
        catch (AhjoProxyException | \DateMalformedStringException $e) {
          $this->failed[] = $document->NativeId;
          $this->logger->warning('Failed to fetch motion @id for meeting @meeting: @message', [
            '@id' => $document->NativeId,
            '@meeting' => $meetingId,
            '@message' => $e->getMessage(),
          ]);
          continue;
        }

        if ($motion) {
          if ($node) {
            $this->existingIds[$document->NativeId] = $node->id();
          }

          yield $motion;
        }
      }
    }
  }

  /**
   * Fetches a single motion.
   *
   * @param \Drupal\paatokset_ahjo_api\Entity\Meeting $meeting
   *   The meeting.
   * @param \stdClass $document
   *   Document from the meeting agenda.
   *
   * @return array<string, mixed>|null
   *   Source row, or NULL if the motion has no content.
   *
   * @throws \Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyException
   * @throws \DateMalformedStringException
   */
  private function fetchMotion(Meeting $meeting, \stdClass $document): ?array {
    $meetingId = $meeting->getAhjoId();
    $item = $this->client->getAgendaItem($document->Language, $meetingId, $document->NativeId);

    if (!$item->html) {
      $this->logger->warning('Motion @id for meeting @meeting has no content.', [
        '@id' => $document->NativeId,
        '@meeting' => $meetingId,
      ]);
      return NULL;
    }

    $case = DecisionParser::parse($item->html)->getCaseIdentifiers();
    $caseLabel = $case['label'] ?? $item->caseIdLabel;
    $caseId = $caseLabel ? str_replace(' ', '-', $caseLabel) : NULL;

    $timestamp = $meeting->getMeetingTimestamp();
    $meetingDate = $timestamp
      ? \DateTimeImmutable::createFromTimestamp($timestamp)->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT)
      : NULL;
    $organizationId = $meeting->getPolicymakerId();
    $language = $item->pdf->Language ?? NULL;

    $record = clone $item->pdf;
    $record->AgendaPoint = $item->agendaPoint;
    $record->MeetingID = $meetingId;

    return [
      'native_id' => $document->NativeId,
      'series_id' => $item->pdf->VersionSeriesId ?? $document->VersionSeriesId ?? NULL,
      'title' => $item->title,
      'language' => in_array($language, self::LANGUAGES, TRUE) ? $language : $document->Language,
      'motion' => $item->html,
      'record' => json_encode($record),
      'attachments' => array_map(json_encode(...), $item->attachments),
      'decision_history' => $item->decisionHistoryHtml,
      'decision_history_pdf' => $item->decisionHistoryPdf ? json_encode($item->decisionHistoryPdf) : NULL,
      'case_id' => $caseId,
      'classification_code' => $case['classification_code'] ?? '',
      'decision_date' => empty($item->pdf->Issued) ? $meetingDate : $this->toStorageDate($item->pdf->Issued),
      'meeting_id' => $meetingId,
      'meeting_date' => $meetingDate,
      'meeting_number' => $meeting->getSequenceNumber(),
      'organization_id' => $organizationId,
      'organization_name' => $meeting->getPolicymakerName(),
      // The third part is the decision section. Motions do not have one.
      'unique_id' => implode('-', [
        $caseId ?: '0',
        $meetingId,
        '0',
        $item->agendaPoint ?? '0',
        $organizationId ?: '0',
      ]),
    ];
  }

  /**
   * Converts Ahjo date to datetime field storage format.
   *
   * @throws \DateMalformedStringException
   */
  private function toStorageDate(string $date): string {
    return (new \DateTimeImmutable($date, new \DateTimeZone('Europe/Helsinki')))
      ->setTimezone(new \DateTimeZone('UTC'))
      ->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

  /**
   * Finds IDs of meeting nodes that can have motions.
   *
   * @return array<int|string>
   *   Node IDs.
   */
  private function queryMeetings(): array {
    $query = $this->entityTypeManager
      ->getStorage('node')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'meeting')
      ->condition('status', 1)
      ->condition('field_meeting_agenda_published', 1)
      ->condition('field_meeting_minutes_published', 0)
      ->sort('field_meeting_date');

    if (!empty($this->configuration['idlist'])) {
      $query->condition('field_meeting_id', array_map(strtoupper(...), $this->configuration['idlist']), 'IN');

      return $query->execute();
    }

    try {
      $query->condition('field_meeting_date', $this->toStorageDate($this->configuration['after'] ?? '-1 week'), '>=');

      if (!empty($this->configuration['before'])) {
        $query->condition('field_meeting_date', $this->toStorageDate($this->configuration['before']), '<=');
      }
    }
    catch (\DateMalformedStringException $e) {
      throw new \InvalidArgumentException("Invalid configuration: {$e->getMessage()}", previous: $e);
    }

    return $query->execute();
  }

  /**
   * Finds the nodes of motions or decisions.
   *
   * @param array<string, string|null> $documents
   *   Series IDs keyed by native ID. Native ID is unique for each document
   *   version. Series ID is shared by all versions of the document.
   *
   * @return array<string, \Drupal\paatokset_ahjo_api\Entity\Decision>
   *   Existing nodes keyed by the given native IDs.
   */
  private function findNodes(array $documents): array {
    // Allow unpublished nodes, so they are not created again.
    $nodes = $this->loadDecisions('field_decision_native_id', array_keys($documents));
    $missing = array_diff_key($documents, $nodes);

    // Create a new node if the previous version was unpublished.
    $series = $this->loadDecisions('field_decision_series_id', array_filter($missing), ['status' => 1]);

    foreach ($missing as $nativeId => $seriesId) {
      $node = $seriesId ? $series[$seriesId] ?? NULL : NULL;

      // The IDs change if the decision was published with a new document, but
      // the migration would still update the node that it created earlier.
      if (!$node && $nid = $this->idMap->lookupDestinationIds(['native_id' => $nativeId])[0][0] ?? NULL) {
        $node = $this->entityTypeManager->getStorage('node')->load($nid);
      }

      if ($node instanceof Decision) {
        $nodes[$nativeId] = $node;
      }
    }

    return $nodes;
  }

  /**
   * Loads decision nodes by field values.
   *
   * @param string $field
   *   Field name.
   * @param string[] $values
   *   Field values.
   * @param array<string, mixed> $conditions
   *   Additional query conditions.
   *
   * @return array<string, \Drupal\paatokset_ahjo_api\Entity\Decision>
   *   Nodes keyed by the field value. The oldest node is used if
   *   multiple nodes have the same value.
   */
  private function loadDecisions(string $field, array $values, array $conditions = []): array {
    if (!$values) {
      return [];
    }

    $storage = $this->entityTypeManager->getStorage('node');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'decision')
      ->condition($field, array_values($values), 'IN')
      ->sort('nid');

    foreach ($conditions as $name => $value) {
      $query->condition($name, $value);
    }

    $nodes = [];
    foreach ($storage->loadMultiple($query->execute()) as $node) {
      if ($node instanceof Decision) {
        $nodes[$node->get($field)->getString()] ??= $node;
      }
    }

    return $nodes;
  }

}
