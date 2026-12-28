<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoMotionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\TestWith;
use Prophecy\Prophecy\ObjectProphecy;

/**
 * Tests the `ahjo_api_motions` source plugin.
 */
#[CoversClass(AhjoMotionSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunTestsInSeparateProcesses]
class AhjoMotionMigrationTest extends AhjoMigrateSourceTestBase {

  private const string MEETING_ID = 'U540202024';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'paatokset_policymakers',
    'system',
    'user',
    'options',
    'node',
    'file',
    'text',
    'filter',
    'field',
    'datetime',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installNodeConfig();
    $this->installConfig('system');
    $this->installEntitySchema('ahjo_case');
  }

  /**
   * Tests that the source defines all fields used by the migration.
   */
  public function testMigration(): void {
    $this->assertMigrationSourceFields('ahjo_motions');
  }

  /**
   * {@inheritdoc}
   */
  #[DataProvider('providerSource')]
  public function testSource(array $source_data, array $expected_data, $expected_count = -1, array $configuration = [], $high_water = NULL): void {
    parent::testSource($source_data, $expected_data, $expected_count, $configuration, $high_water);

    // The source is not countable, so the parent does not notice missing rows.
    // Use a new instance, because the source can be iterated only once. The
    // responses were already consumed, so they must be mocked again.
    parent::setUpSource($source_data);
    $this->assertInstanceOf(ObjectProphecy::class, $this->migration);
    $migration = $this->migration->reveal();
    $this->assertInstanceOf(MigrationInterface::class, $migration);
    $plugin = $this->container
      ->get('plugin.manager.migrate.source')
      ->createInstance('ahjo_api_motions', $configuration, $migration);
    $this->assertInstanceOf(AhjoMotionSource::class, $plugin);
    $this->assertCount(count($expected_data), iterator_to_array($plugin, FALSE));
  }

  /**
   * Data provider for the test.
   *
   * @return array<string, array<int, mixed>>
   *   Test cases.
   */
  public static function providerSource(): array {
    $idlist = ['idlist' => [self::MEETING_ID]];
    $complete = self::item('{A}', '{SA}', [
      'Attachments' => [(object) ['Title' => 'First'], (object) ['Title' => 'Second']],
      'DecisionHistoryHTML' => '<p>History</p>',
      'DecisionHistoryPDF' => (object) ['NativeId' => '{H}'],
    ]);
    $incomplete = self::item('{A}', NULL, ['HTML' => '<p>Content</p>'], ['Issued' => NULL]);
    $empty = self::item('{EMPTY}', '{SEMPTY}', ['HTML' => NULL]);
    $motion = self::item('{A}', '{SA}');
    $sameCase = [
      $motion,
      self::item('{B}', '{SB}', ['AgendaPoint' => '4']),
      self::item('{C}', '{SC}', pdf: ['Language' => 'sv']),
    ];
    $motions = [
      self::item('{UNPUBLISHED}', '{S1}'),
      self::item('{B}', '{S2}'),
      self::item('{C}', '{S3}'),
    ];

    return [
      'all fields' => [
        [
          'meetings' => [self::meeting([$complete])],
          'api' => [json_encode($complete)],
        ],
        [
          [
            'native_id' => '{A}',
            'series_id' => '{SA}',
            'nid' => NULL,
            'title' => 'Test motion',
            'language' => 'fi',
            'motion' => $complete->HTML,
            'record' => json_encode((array) $complete->PDF + [
              'AgendaPoint' => '3',
              'MeetingID' => self::MEETING_ID,
            ]),
            'attachments' => ['{"Title":"First"}', '{"Title":"Second"}'],
            'decision_history' => '<p>History</p>',
            'decision_history_pdf' => '{"NativeId":"{H}"}',
            'case_id' => 'HEL-2020-008126',
            'classification_code' => '00 01 06',
            // Converted from Europe/Helsinki to UTC.
            'decision_date' => '2020-08-28T07:00:00',
            'meeting_id' => self::MEETING_ID,
            'meeting_date' => '2020-09-01T12:30:00',
            'meeting_number' => 24,
            'organization_id' => 'U540',
            'organization_name' => 'Kaupunkiympäristölautakunta',
            // Must match the ID generated for decisions and translations.
            'unique_id' => 'HEL-2020-008126-U540202024-0-3-U540',
          ],
        ],
        -1,
        $idlist,
      ],
      'missing values' => [
        [
          'meetings' => [self::meeting([$incomplete])],
          'api' => [json_encode($incomplete)],
        ],
        [
          [
            'native_id' => '{A}',
            'series_id' => NULL,
            'case_id' => NULL,
            'decision_date' => '2020-09-01T12:30:00',
            'decision_history_pdf' => NULL,
            'unique_id' => '0-U540202024-0-3-U540',
          ],
        ],
        -1,
        $idlist,
      ],
      'agenda item filters' => [
        [
          'meetings' => [
            self::meeting([
              self::item('{EN}', '{SEN}', pdf: ['Language' => 'en']),
              $empty,
              (object) ['AgendaItem' => 'No document', 'PDF' => NULL],
              $motion,
            ]),
            self::meeting([self::item('{M}', '{SM}')], [
              'field_meeting_id' => 'MINUTES',
              'field_meeting_minutes_published' => 1,
            ]),
          ],
          // Other items must not be requested.
          'api' => array_map(json_encode(...), [$empty, $motion]),
        ],
        [['native_id' => '{A}']],
        -1,
        ['idlist' => [self::MEETING_ID, 'MINUTES']],
      ],
      'same case' => [
        [
          'meetings' => [self::meeting($sameCase)],
          'api' => array_map(json_encode(...), $sameCase),
        ],
        [
          ['native_id' => '{A}', 'language' => 'fi', 'unique_id' => 'HEL-2020-008126-U540202024-0-3-U540'],
          ['native_id' => '{B}', 'language' => 'fi', 'unique_id' => 'HEL-2020-008126-U540202024-0-4-U540'],
          // Translations have the same unique ID.
          ['native_id' => '{C}', 'language' => 'sv', 'unique_id' => 'HEL-2020-008126-U540202024-0-3-U540'],
        ],
        -1,
        $idlist,
      ],
      'existing nodes' => [
        [
          'decisions' => [
            self::decision(1, '{UNPUBLISHED}', '{S1}', ['status' => 0]),
            self::decision(2, '{OLD VERSION}', '{S2}'),
            self::decision(3, '{UNPUBLISHED VERSION}', '{S3}', ['status' => 0]),
            self::decision(5, '{DECISION}', '{S5}', ['field_is_decision' => 1]),
          ],
          'meetings' => [
            self::meeting([
              ...$motions,
              self::item('{DECISION}', '{S5}'),
            ]),
          ],
          // Decisions must not be requested.
          'api' => array_map(json_encode(...), $motions),
        ],
        [
          ['native_id' => '{UNPUBLISHED}', 'nid' => 1],
          ['native_id' => '{B}', 'nid' => 2],
          ['native_id' => '{C}', 'nid' => NULL],
        ],
        -1,
        $idlist,
      ],
      'default dates' => [
        [
          'meetings' => self::meetingsByDate(),
          'api' => [json_encode(self::item('{NEW}', '{SNEW}'))],
        ],
        [['native_id' => '{NEW}']],
      ],
      'date search' => [
        [
          'meetings' => self::meetingsByDate(),
          'api' => [json_encode(self::item('{OLD}', '{SOLD}'))],
        ],
        [['native_id' => '{OLD}']],
        -1,
        ['after' => '2020-01-01', 'before' => '2021-01-01'],
      ],
    ];
  }

  /**
   * Tests that other motions are returned before failing the migration.
   *
   * @param string[] $errors
   *   Native IDs of motions that cannot be fetched.
   * @param string[] $expected
   *   Native IDs of returned rows.
   */
  #[TestWith([['{B}'], ['{A}', '{C}']])]
  #[TestWith([['{A}', '{B}', '{C}'], []])]
  public function testFailedRequests(array $errors, array $expected): void {
    $items = [
      self::item('{A}', '{SA}'),
      self::item('{B}', '{SB}'),
      self::item('{C}', '{SC}'),
    ];
    $this->setUpSource([
      'meetings' => [self::meeting($items)],
      // The client throws an exception if the response is not valid JSON.
      'api' => array_map(
        static fn (\stdClass $item) => in_array($item->PDF->NativeId, $errors, TRUE) ? 'error' : json_encode($item),
        $items,
      ),
    ]);

    $plugin = $this->getPlugin(['idlist' => [self::MEETING_ID]]);
    $this->assertInstanceOf(AhjoMotionSource::class, $plugin);

    $rows = [];
    $exception = NULL;
    try {
      foreach ($plugin as $row) {
        $rows[] = $row->getSourceProperty('native_id');
      }
    }
    catch (\RuntimeException $exception) {
    }

    $this->assertSame($expected, $rows);
    $this->assertSame('Failed to fetch motions: ' . implode(', ', $errors), $exception?->getMessage());
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $source_data
   *   Source data with the following optional keys:
   *   - decisions: Values of existing decision nodes.
   *   - meetings: Values of meeting nodes.
   *   - api: Response bodies in the order they are requested.
   */
  protected function setUpSource(array $source_data): void {
    parent::setUpSource($source_data);

    $this->createEntities('node', [
      ...$source_data['decisions'] ?? [],
      ...$source_data['meetings'] ?? [],
    ]);
  }

  /**
   * Gets an agenda item. The API returns the same data as the agenda.
   *
   * @param string $nativeId
   *   Native ID.
   * @param string|null $seriesId
   *   Version series ID.
   * @param array<string, mixed> $values
   *   Overridden values.
   * @param array<string, mixed> $pdf
   *   Overridden document values.
   */
  private static function item(string $nativeId, ?string $seriesId, array $values = [], array $pdf = []): \stdClass {
    return (object) ($values + [
      'AgendaPoint' => '3',
      'Section' => NULL,
      'AgendaItem' => 'Test motion',
      'CaseIDLabel' => NULL,
      'PDF' => (object) ($pdf + [
        'NativeId' => $nativeId,
        'VersionSeriesId' => $seriesId,
        'Type' => 'esitys',
        'FileURI' => 'https://example.com/a.pdf',
        'Language' => 'fi',
        'Issued' => '2020-08-28T10:00:00.000',
      ]),
      'HTML' => file_get_contents(__DIR__ . '/../../../fixtures/meeting.html'),
      'Attachments' => [],
      'DecisionHistoryPDF' => (object) ['NativeId' => NULL],
      'DecisionHistoryHTML' => '',
    ]);
  }

  /**
   * Gets node values for a meeting that has not been held yet.
   *
   * @param \stdClass[] $agenda
   *   Agenda items.
   * @param array<string, mixed> $values
   *   Overridden values.
   *
   * @return array<string, mixed>
   *   Node values.
   */
  private static function meeting(array $agenda, array $values = []): array {
    return $values + [
      'type' => 'meeting',
      'title' => 'Meeting',
      'status' => 1,
      'field_meeting_id' => self::MEETING_ID,
      'field_meeting_sequence_number' => 24,
      'field_meeting_date' => '2020-09-01T12:30:00',
      'field_meeting_dm_id' => 'U540',
      'field_meeting_dm' => 'Kaupunkiympäristölautakunta',
      'field_meeting_agenda_published' => 1,
      'field_meeting_minutes_published' => 0,
      'field_meeting_agenda' => array_map(json_encode(...), $agenda),
    ];
  }

  /**
   * Gets node values for an old and an upcoming meeting.
   *
   * @return array<string, mixed>[]
   *   Node values.
   */
  private static function meetingsByDate(): array {
    return [
      self::meeting([self::item('{OLD}', '{SOLD}')]),
      self::meeting([self::item('{NEW}', '{SNEW}')], [
        'field_meeting_id' => 'NEW',
        'field_meeting_date' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i:s'),
      ]),
    ];
  }

  /**
   * Gets node values for an existing motion or decision.
   *
   * @param int $nid
   *   Node ID.
   * @param string $nativeId
   *   Native ID.
   * @param string $seriesId
   *   Version series ID.
   * @param array<string, mixed> $values
   *   Overridden values.
   *
   * @return array<string, mixed>
   *   Node values.
   */
  private static function decision(int $nid, string $nativeId, string $seriesId, array $values = []): array {
    return $values + [
      'nid' => $nid,
      'type' => 'decision',
      'title' => 'Existing',
      'status' => 1,
      'field_is_decision' => 0,
      'field_decision_native_id' => $nativeId,
      'field_decision_series_id' => $seriesId,
    ];
  }

}
