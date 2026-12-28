<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Unit\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\Row;
use Drupal\paatokset_ahjo_api\Plugin\migrate\process\DecisionContent;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the `ahjo_decision_content` process plugin.
 */
#[Group('paatokset_ahjo_api')]
class DecisionContentTest extends UnitTestCase {

  /**
   * Tests parsing content sections.
   *
   * @param string|null $html
   *   Raw HTML.
   * @param string|null $expected
   *   The expected content.
   */
  #[DataProvider('provideHtml')]
  public function testTransform(?string $html, ?string $expected): void {
    $result = (new DecisionContent([], 'ahjo_decision_content', []))
      ->transform($html, $this->createStub(MigrateExecutableInterface::class), new Row(), 'field_decision_motion_parsed/value');

    $this->assertSame($expected, $result);
  }

  /**
   * Data provider for testTransform().
   *
   * @return array<string, array{string|null, string|null}>
   *   The test cases.
   */
  public static function provideHtml(): array {
    $title = '<h1 class="AsiaOtsikko">Title</h1>';

    return [
      'sections' => [
        $title . '<div class="SisaltoSektio"><h3>Heading</h3><p>First<img src="image.png"></p></div><p>Other</p><div class="SisaltoSektio"><p>Second</p></div>',
        '<h3>Heading</h3><p>First</p><p>Second</p>',
      ],
      'sections in a wrapper' => [
        '<section class="SisaltoSektioToisto"><div class="SisaltoSektio"><p>First</p></div><div class="SisaltoSektio"><p>Second</p></div></section>',
        '<p>First</p><p>Second</p>',
      ],
      'missing charset' => ['<div class="SisaltoSektio"><p>Päätös</p></div>', '<p>Päätös</p>'],
      'title only' => [$title, $title],
      'no text' => ['<div class="SisaltoSektio"><img src="image.png"></div>', NULL],
      'no content' => ['<p>Other</p>', NULL],
      'empty' => ['', NULL],
      'missing' => [NULL, NULL],
    ];
  }

}
