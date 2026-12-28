<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoDecisionmakerSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;

/**
 * Tests migrate source plugin.
 */
#[CoversClass(AhjoDecisionmakerSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunClassInSeparateProcess]
class AhjoDecisionmakerSourcePluginTest extends AhjoMigrateSourceTestBase {

  /**
   * Data provider for the test.
   */
  public static function providerSource(): array {
    return [
      'empty api response' => [
        // Source data.
        [
          'api' => [
            // fi.
            '{"decisionMakers": []}',
            // sv.
            '{"decisionMakers": []}',
          ],
        ],
        // Expected data.
        [],
        // Expected count.
        -1,
        // Configuration.
        [
          'after' => '2025-01-01',
          'before' => '2025-01-08',
          'interval' => 'P7D',
        ],
      ],
      'idlist mode' => [
        // Source data.
        [
          'api' => [
            // getOrganization for 02900.
            self::fixture('organizations-02900.json'),
            self::fixture('organizations-02900.json'),
          ],
        ],
        // Expected data.
        [
          [
            'id' => '02900',
            'name' => 'Kaupunginvaltuusto',
            'existing' => TRUE,
            'type_label' => 'Valtuusto',
            'parent_name' => 'Helsingin kaupunki',
            'langcode' => 'fi',
          ],
          [
            'id' => '02900',
            'name' => 'Kaupunginvaltuusto',
            'existing' => TRUE,
            'type_label' => 'Valtuusto',
            'parent_name' => 'Helsingin kaupunki',
            'langcode' => 'sv',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'idlist' => ['02900'],
        ],
      ],
      'date mode' => [
        // Source data.
        [
          'api' => [
            // getDecisionmakers for fi.
            self::fixture('decisionmakers.json'),
            // getDecisionmakers for sv.
            '{"decisionMakers": []}',
          ],
        ],
        // Expected data - 6 decisionmakers from decisionmakers.json.
        [
          [
            'id' => '00400',
            'name' => 'Kaupunginhallitus',
            'existing' => TRUE,
            'type_label' => 'Hallitus',
            'parent_name' => 'Kaupunginvaltuusto',
          ],
          [
            'id' => 'U4804002020VH1',
            'name' => 'Liikuntapaikkapäällikkö',
            'existing' => TRUE,
            'type_label' => 'Viranhaltija',
            'parent_name' => 'Liikuntapaikat',
          ],
          [
            'id' => 'U4804002030VH1',
            'name' => 'Ulkoilupalvelupäällikkö',
            'existing' => TRUE,
            'type_label' => 'Viranhaltija',
            'parent_name' => 'Ulkoilupalvelut',
          ],
          [
            'id' => 'U4804003010VH1',
            'name' => 'Nuorisotyön aluepäällikkö',
            'existing' => TRUE,
            'type_label' => 'Viranhaltija',
            'parent_name' => 'Itäinen nuorisotyö',
          ],
          [
            'id' => 'U4804003020VH1',
            'name' => 'Nuorisotyön aluepäällikkö',
            'existing' => TRUE,
            'type_label' => 'Viranhaltija',
            'parent_name' => 'Läntinen nuorisotyö',
          ],
          [
            'id' => 'U4804003040VH1',
            'name' => 'Kumppanuuspäällikkö',
            'existing' => TRUE,
            'type_label' => 'Viranhaltija',
            'parent_name' => 'Kumppanuusyksikkö',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'after' => '2025-01-01',
          'before' => '2025-01-08',
          'interval' => 'P7D',
        ],
      ],
    ];
  }

}
