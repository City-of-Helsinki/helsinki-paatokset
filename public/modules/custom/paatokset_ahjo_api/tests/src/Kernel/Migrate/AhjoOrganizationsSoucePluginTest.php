<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\paatokset_ahjo_api\Plugin\migrate\source\AhjoOrganizationSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunClassInSeparateProcess;

/**
 * Tests migrate source plugin.
 */
#[CoversClass(AhjoOrganizationSource::class)]
#[Group('paatokset_ahjo_api')]
#[RunClassInSeparateProcess]
class AhjoOrganizationsSoucePluginTest extends AhjoMigrateSourceTestBase {

  /**
   * {@inheritDoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('ahjo_organization');
  }

  /**
   * {@inheritDoc}
   */
  protected function setUpSource(array $source_data): void {
    parent::setUpSource($source_data);

    $this->createEntities('ahjo_organization', $source_data['db'] ?? []);
  }

  /**
   * Data provider for the test.
   */
  public static function providerSource(): array {
    return [
      [
        // Source data.
        [
          'db' => [],
          'api' => [
            '00001_fi' => self::fixture('organizations-00001.json'),
            '00001_sv' => self::fixture('organizations-00001.json'),
          ],
        ],
        // Expected data.
        self::getExpectedDataWithLangcodes([
          [
            'id' => '00001',
            'organization_above' => NULL,
          ],
          [
            'id' => '02900',
            'organization_above' => '00001',
          ],
        ]),
      ],
      [
        // Source data.
        [
          'db' => [
            [
              'id' => '00001',
              'title' => 'Kaupunginvaltuusto',
              'changed' => 100,
            ],
            [
              'id' => '02900',
              'title' => 'Kaupunginvaltuusto',
              'changed' => 101,
            ],
          ],
          'api' => [
            // Simulate error.
            '00001_fi' => '',
            '00001_sv' => '',
            '02900_fi' => self::fixture('organizations-02900.json'),
            '02900_sv' => self::fixture('organizations-02900.json'),
          ],
        ],
        // Expected data.
        self::getExpectedDataWithLangcodes([
          [
            'id' => '02900',
            'organization_above' => '00001',
          ],
          [
            'id' => '00400',
            'organization_above' => '02900',
          ],
        ]),
      ],
    ];
  }

  /**
   * Adds langcodes to expected data.
   *
   * The process plugins make two requests for each organization. One for
   * each langcode supported by Ahjo API.
   */
  private static function getExpectedDataWithLangcodes(array $expected): array {
    return array_merge(
      array_map(static fn (array $row) => $row + ['langcode' => 'fi'], $expected),
      array_map(static fn (array $row) => $row + ['langcode' => 'sv'], $expected),
    );
  }

}
