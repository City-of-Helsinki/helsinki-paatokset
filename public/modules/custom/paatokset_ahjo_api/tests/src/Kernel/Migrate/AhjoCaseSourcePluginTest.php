<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoCaseSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;

/**
 * Tests migrate source plugin.
 */
#[CoversClass(AhjoCaseSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunClassInSeparateProcess]
class AhjoCaseSourcePluginTest extends AhjoMigrateSourceTestBase {

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('ahjo_case');
  }

  /**
   * Data provider for the test.
   */
  public static function providerSource(): array {
    return [
      'empty api response' => [
        // Source data.
        [
          'api' => [
            '{"cases": []}',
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
            self::fixture('case.json'),
          ],
        ],
        // Expected data.
        [
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
            'classificationCode' => '00 00 03',
            'classificationTitle' => 'Valtuuston aloitetoiminta',
            'status' => 'Ratkaistu',
            'language' => 'fi',
            'publicityClass' => 'Julkinen',
          ],
        ],
        // Expected count.
        -1,
        // Configuration.
        [
          'idlist' => ['HEL-2025-001216'],
        ],
      ],
      'date mode' => [
        // Source data.
        [
          'api' => [
            // First call: getCases returns list.
            self::fixture('cases.json'),
            // Subsequent calls: getCase for each case.
            self::fixture('case.json'),
            self::fixture('case.json'),
            self::fixture('case.json'),
            self::fixture('case.json'),
            self::fixture('case.json'),
          ],
        ],
        // Expected data - 5 cases from cases.json, each fetched individually.
        [
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
          ],
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
          ],
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
          ],
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
          ],
          [
            'id' => 'HEL-2025-001216',
            'caseIdLabel' => 'HEL 2025-001216',
            'title' => 'Valtuustoaloite, Haltialan kotieläintilasta eläinsuojelukeskus',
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
