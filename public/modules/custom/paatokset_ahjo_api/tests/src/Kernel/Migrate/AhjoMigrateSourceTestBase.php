<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Migrate;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\helfi_api_base\Environment\EnvironmentEnum;
use Drupal\helfi_api_base\Environment\EnvironmentResolverInterface;
use Drupal\helfi_api_base\Environment\Project;
use Drupal\migrate\Plugin\MigrationInterface;
use Drupal\migrate\Plugin\MigrationPluginManagerInterface;
use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyClient;
use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyClientInterface;
use Drupal\Tests\helfi_api_base\Kernel\KernelTestBase as ApiBaseKernelTestBase;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\Tests\helfi_api_base\Traits\EnvironmentResolverTrait;
use Drupal\Tests\migrate\Kernel\MigrateSourceTestBase;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Base class for Ahjo migrate source plugin tests.
 *
 * Source data has the following optional keys:
 * - api: Response bodies in the order they are requested.
 * - db: Values of entities that exist before the migration.
 * - nodes: Values of nodes that exist before the migration.
 *
 * @phpstan-type SourceData array{
 *   api?: array<int|string, string>,
 *   db?: list<array<string, mixed>>,
 *   nodes?: list<array<string, mixed>>,
 * }
 * @phpstan-type SourceDataSet array{
 *   0: SourceData,
 *   1: array<int, array<string, mixed>>,
 *   2?: int,
 *   3?: array<string, mixed>,
 * }
 */
abstract class AhjoMigrateSourceTestBase extends MigrateSourceTestBase {

  use ApiTestTrait;
  use EnvironmentResolverTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'paatokset_ahjo_api',
    'json_field',
    'path_alias',
    'pathauto',
    'token',
  ];

  /**
   * {@inheritdoc}
   *
   * @phpstan-return string[]
   */
  protected static function getModulesToEnable($class): array {
    // Read modules from helfi_api_base, so new dependencies do not break these
    // tests.
    return array_values(array_unique([
      ...parent::getModulesToEnable(ApiBaseKernelTestBase::class),
      ...parent::getModulesToEnable($class),
    ]));
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->container->set(EnvironmentResolverInterface::class, $this->getEnvironmentResolver(
      Project::PAATOKSET,
      EnvironmentEnum::Test->value
    ));
  }

  /**
   * {@inheritdoc}
   *
   * @param SourceData $source_data
   *   Source data.
   * @param array<int, array<string, mixed>> $expected_data
   *   Expected rows.
   * @param mixed $expected_count
   *   Expected count. Ahjo sources are not countable, so this is always -1.
   * @param array<string, mixed> $configuration
   *   Source plugin configuration.
   * @param mixed $high_water
   *   The value of the high water field.
   */
  #[DataProvider('providerSource')]
  public function testSource(array $source_data, array $expected_data, $expected_count = -1, array $configuration = [], $high_water = NULL): void {
    $this->setUpSource($source_data);

    parent::testSource($source_data, $expected_data, $expected_count, $configuration, $high_water);
  }

  /**
   * Prepares the environment before the source plugin is created.
   *
   * The base class handles only the 'api' key.
   *
   * @param SourceData $source_data
   *   Source data from the data provider.
   */
  protected function setUpSource(array $source_data): void {
    $this->container->set(AhjoProxyClientInterface::class, new AhjoProxyClient(
      $this->createMockHttpClient(
        array_map(static fn (string $body) => new Response(body: $body), $source_data['api'] ?? [])
      ),
      $this->container->get(EnvironmentResolverInterface::class),
      $this->container->get(ConfigFactoryInterface::class),
      $this->container->get('logger.channel.paatokset_ahjo_api'),
    ));
  }

  /**
   * Installs Ahjo node types and their fields.
   */
  protected function installNodeConfig(): void {
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('path_alias');
    $this->installSchema('node', 'node_access');
    $this->installConfig('paatokset_ahjo_api');
  }

  /**
   * Creates and saves entities.
   *
   * @param string $entityType
   *   Entity type ID.
   * @param array<int, array<string, mixed>> $rows
   *   Entity values.
   */
  protected function createEntities(string $entityType, array $rows): void {
    $storage = $this->container->get(EntityTypeManagerInterface::class)->getStorage($entityType);

    foreach ($rows as $row) {
      $storage->create($row)->save();
    }
  }

  /**
   * Asserts that the source defines all fields used by the migration.
   *
   * @param string $migrationId
   *   Migration that uses the source plugin under test.
   */
  protected function assertMigrationSourceFields(string $migrationId): void {
    $migration = $this->container
      ->get(MigrationPluginManagerInterface::class)
      ->createInstance($migrationId);
    $this->assertInstanceOf(MigrationInterface::class, $migration);

    $source = $migration->getSourcePlugin();
    $this->assertSame(ltrim($this->getPluginClass(), '\\'), $source::class);

    foreach ($migration->getProcess() as $process) {
      foreach ($process as $definition) {
        foreach ((array) ($definition['source'] ?? []) as $field) {
          $this->assertArrayHasKey($field, $source->fields());
        }
      }
    }
  }

  /**
   * Reads a fixture file.
   *
   * @param string $name
   *   File name in the fixtures directory.
   */
  protected static function fixture(string $name): string {
    return file_get_contents(__DIR__ . "/../../../fixtures/$name") ?: throw new \InvalidArgumentException("Fixture $name not found");
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-return array<int|string, SourceDataSet>
   *   Data sets for ::testSource().
   */
  abstract public static function providerSource(): array;

}
