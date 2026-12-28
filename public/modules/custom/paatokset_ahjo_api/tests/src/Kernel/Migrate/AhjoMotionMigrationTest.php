<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\node\NodeInterface;
use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyClientInterface;
use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyException;
use Drupal\paatokset_ahjo_api\AhjoProxy\DTO\AhjoAgendaItem;
use Drupal\paatokset_ahjo_api\Drush\Commands\DTO\MigrateSettings;
use Drupal\paatokset_ahjo_api\Queue\AhjoMigrationDriver;
use Drupal\Tests\node\Traits\NodeCreationTrait;
use Drupal\Tests\paatokset_ahjo_api\Kernel\AhjoEntityKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;

/**
 * Tests the `ahjo_motions` migration and its source plugin.
 */
#[Group('paatokset_ahjo_api')]
#[RunTestsInSeparateProcesses]
class AhjoMotionMigrationTest extends AhjoEntityKernelTestBase {

  use NodeCreationTrait;
  use ProphecyTrait;

  private const string MEETING_ID = 'U540202024';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
  ];

  /**
   * API responses keyed by native ID. NULL means that the request fails.
   *
   * @var array<string, \stdClass|null>
   */
  private array $responses = [];

  /**
   * Native IDs that were requested from the API.
   *
   * @var string[]
   */
  private array $requests = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    ConfigurableLanguage::createFromLangcode('fi')->save();
    ConfigurableLanguage::createFromLangcode('sv')->save();

    // These fields exist only in the site configuration.
    $fields = [
      'field_decision_motion_parsed' => 'text_long',
      'field_decision_history_pdf' => 'json_native',
    ];
    foreach ($fields as $name => $type) {
      FieldStorageConfig::create([
        'entity_type' => 'node',
        'field_name' => $name,
        'type' => $type,
      ])->save();
      FieldConfig::create([
        'entity_type' => 'node',
        'bundle' => 'decision',
        'field_name' => $name,
      ])->save();
    }

    $test = $this;
    $client = $this->prophesize(AhjoProxyClientInterface::class);
    $client->getAgendaItem(Argument::cetera())->will(static function (array $args) use ($test): AhjoAgendaItem {
      [, , $nativeId] = $args;
      $test->requests[] = $nativeId;

      if (empty($test->responses[$nativeId])) {
        throw new AhjoProxyException('test error');
      }

      return AhjoAgendaItem::fromAhjoObject($test->responses[$nativeId]);
    });
    $this->container->set(AhjoProxyClientInterface::class, $client->reveal());
  }

  /**
   * Tests that all motion fields are imported.
   */
  public function testMotionIsImported(): void {
    $item = $this->createItem('{A}', '{SA}');
    $item->Attachments = [(object) ['Title' => 'First'], (object) ['Title' => 'Second']];
    $item->DecisionHistoryHTML = '<p>History</p>';
    $item->DecisionHistoryPDF = (object) ['NativeId' => '{H}'];
    $this->createMeeting([$item]);

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import());

    $motion = $this->loadMotion('{A}');
    $expected = [
      'title' => 'Test motion',
      'langcode' => 'fi',
      'status' => '1',
      'field_full_title' => 'Test motion',
      'field_is_decision' => '0',
      'field_outdated_document' => '1',
      'field_record_language_checked' => '1',
      'field_decision_series_id' => '{SA}',
      // Must match the ID generated for decisions and translations.
      'field_unique_id' => 'HEL-2020-008126-U540202024-0-3-U540',
      'field_diary_number' => 'HEL-2020-008126',
      'field_classification_code' => '00 01 06',
      'field_top_category_name' => 'Hallintoasiat',
      'field_decision_history' => '<p>History</p>',
      // Converted from Europe/Helsinki to UTC.
      'field_decision_date' => '2020-08-28T07:00:00',
      'field_meeting_id' => self::MEETING_ID,
      'field_meeting_date' => '2020-09-01T12:30:00',
      'field_meeting_sequence_number' => '24',
      'field_policymaker_id' => 'U540',
      'field_dm_org_name' => 'Kaupunkiympäristölautakunta',
    ];
    foreach ($expected as $field => $value) {
      $this->assertEquals($value, $motion->get($field)->value, $field);
    }

    $this->assertSame($item->HTML, $motion->get('field_decision_motion')->value);
    $this->assertNotEmpty($motion->get('field_decision_motion_parsed')->value);
    $this->assertEquals(['NativeId' => '{H}'], json_decode($motion->get('field_decision_history_pdf')->value, TRUE));

    $attachments = array_column($motion->get('field_decision_attachments')->getValue(), 'value');
    $this->assertSame(['First', 'Second'], array_map(static fn (string $json) => json_decode($json)->Title, $attachments));

    $record = json_decode($motion->get('field_decision_record')->value, TRUE);
    $this->assertSame('https://example.com/a.pdf', $record['FileURI']);
    $this->assertSame('3', $record['AgendaPoint']);
    $this->assertSame(self::MEETING_ID, $record['MeetingID']);
  }

  /**
   * Tests motions that have only the minimum amount of data.
   */
  public function testMissingValues(): void {
    $item = $this->createItem('{A}', NULL);
    $item->HTML = '<p>Content</p>';
    $item->PDF->Issued = NULL;
    // Series ID and case are missing from this too. Must not be mixed up.
    $other = clone $item;
    $other->PDF = (object) (['NativeId' => '{B}'] + (array) $item->PDF);
    $this->responses['{B}'] = $other;
    $this->createMeeting([$item, $other]);

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import());
    $this->assertCount(2, $this->loadMotions());

    $motion = $this->loadMotion('{A}');
    $this->assertSame('0-U540202024-0-3-U540', $motion->get('field_unique_id')->value);
    $this->assertSame('2020-09-01T12:30:00', $motion->get('field_decision_date')->value);
    $this->assertTrue($motion->get('field_decision_history_pdf')->isEmpty());
  }

  /**
   * Tests which agenda items are imported.
   */
  public function testAgendaItemFilters(): void {
    $english = $this->createItem('{EN}', '{SEN}');
    $english->PDF->Language = 'en';
    $empty = $this->createItem('{EMPTY}', '{SEMPTY}');
    $empty->HTML = NULL;

    $this->createMeeting([
      $english,
      $empty,
      (object) ['AgendaItem' => 'No document', 'PDF' => NULL],
      $this->createItem('{A}', '{SA}'),
    ]);
    $this->createMeeting([$this->createItem('{M}', '{SM}')], [
      'field_meeting_id' => 'MINUTES',
      'field_meeting_minutes_published' => 1,
    ]);

    // Motions without content cannot be fixed by trying again.
    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import([self::MEETING_ID, 'MINUTES']));
    $this->assertSame(['{EMPTY}', '{A}'], $this->requests);
    $this->assertCount(1, $this->loadMotions());
  }

  /**
   * Tests that meetings are searched by date if IDs are not given.
   */
  public function testDateSearch(): void {
    $this->createMeeting([$this->createItem('{OLD}', '{SOLD}')]);
    $this->createMeeting([$this->createItem('{NEW}', '{SNEW}')], [
      'field_meeting_id' => 'NEW',
      'field_meeting_date' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i:s'),
    ]);

    $driver = $this->container->get(AhjoMigrationDriver::class);
    $driver->import(new MigrateSettings(before: 'now'), 'ahjo_motions');
    $this->assertSame([], $this->requests);

    $driver->import(new MigrateSettings(), 'ahjo_motions');
    $this->assertSame(['{NEW}'], $this->requests);

    $driver->import(new MigrateSettings(after: '2020-01-01', before: '2021-01-01'), 'ahjo_motions');
    $this->assertSame(['{NEW}', '{OLD}'], $this->requests);
  }

  /**
   * Tests that a failed request does not prevent importing other motions.
   */
  public function testPartialFailure(): void {
    $this->createMeeting([
      $this->createItem('{A}', '{SA}'),
      $this->createItem('{B}', '{SB}'),
      $this->createItem('{C}', '{SC}'),
    ]);

    $response = $this->responses['{B}'];
    $this->responses['{B}'] = NULL;

    // The migration must fail, so the queue tries again.
    $this->assertSame(MigrationInterface::RESULT_FAILED, $this->import());
    $this->assertCount(2, $this->loadMotions());
    $this->loadMotion('{A}');
    $this->loadMotion('{C}');

    $this->responses['{B}'] = $response;
    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import());
    $this->assertCount(3, $this->loadMotions());
  }

  /**
   * Tests that the migration fails if nothing could be fetched.
   */
  public function testCompleteFailure(): void {
    $this->createMeeting([$this->createItem('{A}', '{SA}')]);
    $this->responses = [];

    $this->assertSame(MigrationInterface::RESULT_FAILED, $this->import());
    $this->assertCount(0, $this->loadMotions());
  }

  /**
   * Tests that only changed motions are saved again.
   */
  public function testMotionIsUpdated(): void {
    $item = $this->createItem('{A}', '{SA}');
    $meeting = $this->createMeeting([$item]);
    $this->import();

    // Detect saves by changing a value that the migration would overwrite.
    $motion = $this->loadMotion('{A}');
    $motion->set('field_dm_org_name', 'changed')->save();

    $this->import();
    $this->assertSame('changed', $this->loadMotion('{A}')->get('field_dm_org_name')->value);

    $item->AgendaItem = 'New title';
    $this->import();
    $this->assertSame('New title', $this->loadMotion('{A}')->label());

    // New version of the document has the same series ID.
    $version = $this->createItem('{A2}', '{SA}');
    $meeting->set('field_meeting_agenda', [json_encode($version)])->save();
    $this->import();
    $this->assertCount(1, $this->loadMotions());
    $this->assertEquals($motion->id(), $this->loadMotion('{A2}')->id());
  }

  /**
   * Tests that unpublished motions are updated but not published.
   */
  public function testUnpublishedMotion(): void {
    $item = $this->createItem('{A}', '{SA}');
    $this->createMeeting([$item]);
    $this->import();
    $this->loadMotion('{A}')->setUnpublished()->save();

    $item->AgendaItem = 'New title';
    $this->import();

    $this->assertCount(1, $this->loadMotions());
    $this->assertSame('New title', $this->loadMotion('{A}')->label());
    $this->assertFalse($this->loadMotion('{A}')->isPublished());
  }

  /**
   * Tests that motions of the same case are separate nodes.
   *
   * Translations are also separate nodes, but they have the same unique ID.
   */
  public function testSameCase(): void {
    $another = $this->createItem('{B}', '{SB}');
    $another->AgendaPoint = '4';
    $translation = $this->createItem('{C}', '{SC}');
    $translation->PDF->Language = 'sv';
    $this->createMeeting([$this->createItem('{A}', '{SA}'), $another, $translation]);

    $this->import();

    $this->assertCount(3, $this->loadMotions());
    $uniqueId = $this->loadMotion('{A}')->get('field_unique_id')->value;
    $this->assertNotSame($uniqueId, $this->loadMotion('{B}')->get('field_unique_id')->value);
    $this->assertSame($uniqueId, $this->loadMotion('{C}')->get('field_unique_id')->value);
    $this->assertSame('sv', $this->loadMotion('{C}')->language()->getId());
    $this->assertSame('Förvaltningsärenden', $this->loadMotion('{C}')->get('field_top_category_name')->value);
  }

  /**
   * Tests that decisions are not overwritten.
   */
  public function testDecisionIsNotOverwritten(): void {
    $item = $this->createItem('{A}', '{SA}');
    $this->createMeeting([$item]);
    $this->import();

    $decision = $this->loadMotion('{A}');
    $decision->set('field_is_decision', 1)->set('title', 'Decision')->save();
    $this->requests = [];
    $item->AgendaItem = 'New title';

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import());
    $this->assertSame([], $this->requests);

    // The decision can be published with a new document.
    $decision
      ->set('field_decision_native_id', '{D}')
      ->set('field_decision_series_id', '{SD}')
      ->save();

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $this->import());
    $this->assertSame([], $this->requests);
    $this->assertCount(1, $this->loadMotions());
    $this->assertSame('Decision', $this->loadMotion('{D}')->label());
  }

  /**
   * Runs the migration.
   *
   * @param string[] $meetings
   *   Meeting IDs.
   */
  private function import(array $meetings = [self::MEETING_ID]): int {
    return $this->container
      ->get(AhjoMigrationDriver::class)
      ->import(new MigrateSettings(idlist: $meetings), 'ahjo_motions');
  }

  /**
   * Creates an agenda item and registers it as an API response.
   */
  private function createItem(string $nativeId, ?string $seriesId): \stdClass {
    return $this->responses[$nativeId] = (object) [
      'AgendaPoint' => '3',
      'Section' => NULL,
      'AgendaItem' => 'Test motion',
      'CaseIDLabel' => NULL,
      'PDF' => (object) [
        'NativeId' => $nativeId,
        'VersionSeriesId' => $seriesId,
        'Type' => 'esitys',
        'FileURI' => 'https://example.com/a.pdf',
        'Language' => 'fi',
        'Issued' => '2020-08-28T10:00:00.000',
      ],
      'HTML' => file_get_contents(__DIR__ . '/../../../fixtures/meeting.html'),
      'Attachments' => [],
      'DecisionHistoryPDF' => (object) ['NativeId' => NULL],
      'DecisionHistoryHTML' => '',
    ];
  }

  /**
   * Creates a meeting that has not been held yet.
   *
   * @param \stdClass[] $agenda
   *   Agenda items.
   * @param array<string, mixed> $values
   *   Field values.
   */
  private function createMeeting(array $agenda, array $values = []): NodeInterface {
    return $this->createNode($values + [
      'type' => 'meeting',
      'status' => NodeInterface::PUBLISHED,
      'field_meeting_id' => self::MEETING_ID,
      'field_meeting_sequence_number' => 24,
      'field_meeting_date' => '2020-09-01T12:30:00',
      'field_meeting_dm_id' => 'U540',
      'field_meeting_dm' => 'Kaupunkiympäristölautakunta',
      'field_meeting_agenda_published' => 1,
      'field_meeting_minutes_published' => 0,
      'field_meeting_agenda' => array_map(json_encode(...), $agenda),
    ]);
  }

  /**
   * Loads all motions and decisions.
   *
   * @param array<string, string> $properties
   *   Properties to filter by.
   *
   * @return \Drupal\node\NodeInterface[]
   *   The nodes.
   */
  private function loadMotions(array $properties = []): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $storage->resetCache();

    return $storage->loadByProperties(['type' => 'decision'] + $properties);
  }

  /**
   * Loads a motion by native ID.
   */
  private function loadMotion(string $nativeId): NodeInterface {
    $motions = $this->loadMotions(['field_decision_native_id' => $nativeId]);
    $this->assertCount(1, $motions);

    return reset($motions);
  }

}
