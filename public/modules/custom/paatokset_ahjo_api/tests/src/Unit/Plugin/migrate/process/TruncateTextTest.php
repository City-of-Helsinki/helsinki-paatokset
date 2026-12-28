<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Unit\Plugin\migrate\process;

use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\paatokset_ahjo_api\Plugin\migrate\process\TruncateText;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the `ahjo_truncate` process plugin.
 */
#[Group('paatokset_ahjo_api')]
class TruncateTextTest extends UnitTestCase {

  /**
   * Tests truncating text.
   *
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param string $value
   *   Text to truncate.
   * @param string $expected
   *   The expected text.
   */
  #[DataProvider('provideText')]
  public function testTruncate(array $configuration, string $value, string $expected): void {
    $this->assertSame($expected, $this->transform($configuration, $value));
  }

  /**
   * Data provider for testTruncate().
   *
   * @return array<string, array{array<string, mixed>, string, string}>
   *   The test cases.
   */
  public static function provideText(): array {
    return [
      'short text' => [[], 'Pöytäkirja', 'Pöytäkirja'],
      'maximum length' => [[], str_repeat('ä', 255), str_repeat('ä', 255)],
      'too long' => [[], str_repeat('ä', 256), str_repeat('ä', 254) . '…'],
      'word boundary' => [['length' => 15], 'Kaupunginhallitus päättää', 'Kaupunginhalli…'],
    ];
  }

  /**
   * Tests that invalid values fail the row.
   */
  public function testInvalidValue(): void {
    $this->expectException(MigrateException::class);
    $this->transform([], NULL);
  }

  /**
   * Runs the plugin.
   *
   * @param array<string, mixed> $configuration
   *   Plugin configuration.
   * @param mixed $value
   *   Source value.
   */
  private function transform(array $configuration, mixed $value): string {
    return (new TruncateText($configuration, 'ahjo_truncate', []))
      ->transform($value, $this->createStub(MigrateExecutableInterface::class), new Row(), 'title');
  }

}
