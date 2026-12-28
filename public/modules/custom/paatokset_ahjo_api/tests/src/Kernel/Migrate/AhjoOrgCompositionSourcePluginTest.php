<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoOrgCompositionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;

/**
 * Tests migrate source plugin.
 */
#[CoversClass(AhjoOrgCompositionSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunClassInSeparateProcess]
class AhjoOrgCompositionSourcePluginTest extends AhjoMigrateSourceTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'options',
    'node',
    'paatokset_policymakers',
    'file',
    'text',
    'filter',
    'field',
    'datetime',
  ];

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installNodeConfig();
  }

  /**
   * {@inheritDoc}
   */
  protected function setUpSource(array $source_data): void {
    parent::setUpSource($source_data);

    $this->createEntities('node', $source_data['nodes'] ?? []);
  }

  /**
   * Data provider for the test.
   */
  public static function providerSource(): array {
    return [
      'no policymaker nodes' => [
        // Source data.
        [
          'nodes' => [],
          'api' => [],
        ],
        // Expected data.
        [],
        // Expected count.
        -1,
        // Configuration.
        [
          'orgs' => 'all',
        ],
      ],
      'active orgs mode' => [
        // Source data.
        [
          'nodes' => [
            [
              'type' => 'policymaker',
              'status' => 1,
              'title' => 'Kaupunginvaltuusto',
              'field_policymaker_id' => '02900',
              'field_organization_type' => 'Valtuusto',
              'field_policymaker_existing' => TRUE,
            ],
            // Inactive org should be excluded.
            [
              'type' => 'policymaker',
              'status' => 1,
              'title' => 'Inactive org',
              'field_policymaker_id' => '99999',
              'field_organization_type' => 'Hallitus',
              'field_policymaker_existing' => FALSE,
            ],
          ],
          'api' => [
            // getDecisionmaker for 02900.
            self::fixture('decisionmaker-02900.json'),
          ],
        ],
        // Expected data - only the active org.
        [
          [
            'id' => '02900',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'orgs' => 'active',
        ],
      ],
      'all orgs mode' => [
        // Source data.
        [
          'nodes' => [
            [
              'type' => 'policymaker',
              'status' => 1,
              'title' => 'Kaupunginvaltuusto',
              'field_policymaker_id' => '02900',
              'field_organization_type' => 'Valtuusto',
              'field_policymaker_existing' => TRUE,
            ],
            [
              'type' => 'policymaker',
              'status' => 1,
              'title' => 'Inactive org',
              'field_policymaker_id' => '00400',
              'field_organization_type' => 'Hallitus',
              'field_policymaker_existing' => FALSE,
            ],
          ],
          'api' => [
            // getDecisionmaker for each org.
            self::fixture('decisionmaker-02900.json'),
            self::fixture('decisionmaker-02900.json'),
          ],
        ],
        // Expected data - both orgs.
        [
          [
            'id' => '02900',
          ],
          [
            'id' => '02900',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'orgs' => 'all',
        ],
      ],
      'ids mode' => [
        // Source data.
        [
          'nodes' => [
            [
              'type' => 'policymaker',
              'status' => 1,
              'title' => 'Kaupunginvaltuusto',
              'field_policymaker_id' => '02900',
              'field_organization_type' => 'Valtuusto',
              'field_policymaker_existing' => TRUE,
            ],
          ],
          'api' => [
            self::fixture('decisionmaker-02900.json'),
          ],
        ],
        // Expected data.
        [
          [
            'id' => '02900',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'idlist' => ['02900'],
        ],
      ],
    ];
  }

}
