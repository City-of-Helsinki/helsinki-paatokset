<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\paatokset_ahjo_api\Plugin\migrate\process\DecisionStatus;
use Drupal\Tests\paatokset_ahjo_api\Kernel\KernelTestBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the `ahjo_decision_status` process plugin.
 */
#[Group('paatokset_ahjo_api')]
#[RunTestsInSeparateProcesses]
class DecisionStatusTest extends KernelTestBase {

  private const array COMPLETE = [
    'pdf_file_uri' => 'https://ahjojulkaisu.hel.fi/88A9AB92-0768-CD70-95B4-A07FD5100006.pdf',
    'content' => '<p>Content</p>',
    'motion' => '<p>Motion</p>',
    'organization_id' => 'U540',
    'section' => '434',
    'meeting_date' => '2026-09-01T15:30:00.000',
    'decision_date' => '2026-09-01T03:00:00.000',
  ];

  /**
   * {@inheritdoc}
   *
   * The disallowed_decisions config entity has no config schema.
   */
  // phpcs:ignore DrupalPractice.Objects.StrictSchemaDisabled.StrictConfigSchema
  protected $strictConfigSchema = FALSE;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->get('entity_type.manager')
      ->getStorage('disallowed_decisions')
      ->create([
        'id' => 'u320200101010vh1',
        'label' => 'Disallowed',
        'configuration' => "2025\n12\n---\n2026\n34",
      ])
      ->save();
  }

  /**
   * Tests the publication status.
   *
   * @param array<string, mixed> $overrides
   *   Values to override in a complete decision.
   * @param int $expected
   *   The expected status.
   */
  #[DataProvider('provideDecisions')]
  public function testStatus(array $overrides, int $expected): void {
    $plugin = $this->container->get('plugin.manager.migrate.process')
      ->createInstance('ahjo_decision_status');
    $this->assertInstanceOf(DecisionStatus::class, $plugin);

    $value = array_values(array_merge(self::COMPLETE, $overrides));
    $status = $plugin->transform($value, $this->createMock(MigrateExecutableInterface::class), new Row(), 'status');

    $this->assertSame($expected, $status);
  }

  /**
   * Data provider for testStatus().
   *
   * @return array<string, array{array<string, mixed>, int}>
   *   The test cases.
   */
  public static function provideDecisions(): array {
    return [
      'complete' => [[], 1],
      'content only' => [['motion' => NULL], 1],
      'motion only' => [['content' => ''], 1],
      'missing file URI' => [['pdf_file_uri' => NULL], 0],
      'missing content and motion' => [['content' => NULL, 'motion' => ''], 0],
      'disallowed' => [['organization_id' => 'U320200101010VH1', 'section' => '34'], 0],
      'disallowed by decision date' => [
        [
          'organization_id' => 'U320200101010VH1',
          'section' => '12',
          'meeting_date' => '2026-01-02T10:00:00.000',
          'decision_date' => '2025-12-30T10:00:00.000',
        ],
        0,
      ],
      'other section of a disallowed organization' => [['organization_id' => 'U320200101010VH1', 'section' => '35'], 1],
      'missing dates' => [['meeting_date' => NULL, 'decision_date' => NULL], 1],
    ];
  }

}
