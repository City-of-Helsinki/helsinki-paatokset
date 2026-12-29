<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoInitiativeSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;

/**
 * Tests migrate source plugin.
 */
#[CoversClass(AhjoInitiativeSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunClassInSeparateProcess]
class AhjoInitiativeSoucePluginTest extends AhjoMigrateSourceTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'paatokset_ahjo_proxy',
    'file',
    'system',
    'node',
    'user',
    'field',
  ];

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installEntitySchema('node');

    $fieldsToCreate = [
      'field_trustee_id',
    ];

    NodeType::create([
      'type' => 'trustee',
      'name' => 'Trustee',
    ])->save();

    foreach ($fieldsToCreate as $field) {
      FieldStorageConfig::create([
        'field_name' => $field,
        'entity_type' => 'node',
        'type' => 'string',
        'cardinality' => 1,
        'settings' => [],
      ])->save();

      FieldConfig::create([
        'field_name' => $field,
        'entity_type' => 'node',
        'bundle' => 'trustee',
        'label' => 'Trustee',
        'settings' => [],
      ])->save();
    }

    $this->installEntitySchema('path_alias');
  }

  /**
   * Tests migration configuration.
   */
  public function testMigration(): void {
    $this->assertMigrationSourceFields('ahjo_initiatives');
  }

  /**
   * {@inheritDoc}
   */
  protected function setUpSource(array $source_data): void {
    parent::setUpSource($source_data);

    $this->createEntities('node', $source_data['db'] ?? []);
  }

  /**
   * Data provider for the test.
   */
  public static function providerSource(): array {
    return [
      [
        // Source data.
        [],
        // Expected data.
        [],
      ],
      [
        // Source data.
        [
          'api' => [
            self::fixture('trustee.json'),
          ],
          'db' => [
            [
              'type' => 'trustee',
              'id' => '00001',
              'title' => 'Kaupunginvaltuusto',
              'changed' => 100,
            ],
          ],
        ],
        // Expected data.
        [
          [
            'Title' => 'Valtuustoaloite 22.09.2021 Stansvikin kaavan muuttaminen',
            'Date' => 1632243600,
            'FileURI' => 'https://ahjojulkaisu.hel.fi/E764C79F-DA18-C784-9A76-7C0EE8800000.pdf',
            'Trustee' => 'test-trustee',
            'Trustee_NID' => '1',
          ],
        ],
      ],
    ];
  }

}
