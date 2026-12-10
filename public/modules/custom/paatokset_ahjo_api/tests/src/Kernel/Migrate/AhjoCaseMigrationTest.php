<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\migrate\MigrateExecutable;
use Drupal\migrate\MigrateMessage;
use Drupal\migrate\Plugin\MigrateIdMapInterface;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Row;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\paatokset_ahjo_api\Kernel\AhjoEntityKernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the node based `ahjo_cases` migration.
 */
#[Group('paatokset_ahjo_api')]
#[RunTestsInSeparateProcesses]
class AhjoCaseMigrationTest extends AhjoEntityKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'language',
    'migrate_plus',
    'paatokset_ahjo_proxy',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // The migration imports cases in Finnish.
    ConfigurableLanguage::createFromLangcode('fi')->save();
  }

  /**
   * Rows without a case ID are skipped and existing nodes are left alone.
   *
   * Ahjo returns an empty response for cases it cannot find, which used to
   * produce a row with an empty case ID. If the id map already pointed the
   * empty ID to a node, the migration tried to re-insert that node and failed
   * with a duplicate UUID error.
   */
  public function testEmptyCaseIdIsSkipped(): void {
    $node = Node::create([
      'type' => 'case',
      'title' => 'NO TITLE',
      'langcode' => 'fi',
    ]);
    $node->save();
    $nid = $node->id();
    $uuid = $node->uuid();

    // The migrate_plus JSON parser sets every field of an empty item to ''.
    $fields = array_column($this->getMigration([])->getSourceConfiguration()['fields'], 'name');
    $migration = $this->getMigration([array_fill_keys($fields, '')]);

    // Simulate a stale map row left behind by an earlier empty response.
    $migration->getIdMap()->saveIdMapping(
      new Row(['case_id' => ''], ['case_id' => ['type' => 'string']]),
      [$nid],
    );

    $result = (new MigrateExecutable($migration, new MigrateMessage()))->import();

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $result);
    $this->assertCount(1, $this->loadCaseNodes());

    $reloaded = Node::load($nid);
    $this->assertInstanceOf(NodeInterface::class, $reloaded);
    $this->assertSame($uuid, $reloaded->uuid());
    $this->assertSame('NO TITLE', $reloaded->label());

    $map = $migration->getIdMap()->getRowBySource(['case_id' => '']);
    $this->assertEquals(MigrateIdMapInterface::STATUS_IGNORED, $map['source_row_status']);
  }

  /**
   * Rows with a case ID are still imported.
   */
  public function testCaseIsImported(): void {
    $migration = $this->getMigration([
      [
        'case_id' => 'HEL-2026-000001',
        'case_id_label' => 'HEL 2026-000001',
        'title' => 'Test case',
        'created' => '2026-01-01T10:00:00.000',
        'acquired' => '2026-01-02T10:00:00.000',
        'classification_code' => '00 01 02',
        'classification_title' => 'Test classification',
      ],
    ]);

    $result = (new MigrateExecutable($migration, new MigrateMessage()))->import();

    $this->assertSame(MigrationInterface::RESULT_COMPLETED, $result);

    $nodes = $this->loadCaseNodes();
    $this->assertCount(1, $nodes);

    $node = reset($nodes);
    $this->assertSame('Test case', $node->label());
    $this->assertSame('HEL-2026-000001', $node->get('field_diary_number')->value);
  }

  /**
   * Creates the single case migration with embedded source rows.
   *
   * @param array<int, array<string, string>> $rows
   *   Source rows.
   *
   * @return \Drupal\migrate\Plugin\MigrationInterface
   *   The migration.
   */
  private function getMigration(array $rows): MigrationInterface {
    $migration = $this->container->get('plugin.manager.migration')
      ->createInstance('ahjo_cases:single', [
        'source' => [
          'plugin' => 'embedded_data',
          'data_rows' => $rows,
          'ids' => [
            'case_id' => ['type' => 'string'],
          ],
        ],
      ]);
    $this->assertInstanceOf(MigrationInterface::class, $migration);

    return $migration;
  }

  /**
   * Loads all case nodes.
   *
   * @return \Drupal\node\NodeInterface[]
   *   Case nodes.
   */
  private function loadCaseNodes(): array {
    return $this->container->get('entity_type.manager')
      ->getStorage('node')
      ->loadByProperties(['type' => 'case']);
  }

}
