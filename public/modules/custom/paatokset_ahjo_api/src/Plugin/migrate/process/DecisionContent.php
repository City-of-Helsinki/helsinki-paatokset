<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\migrate\process;

use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Dom\HTMLDocument;

/**
 * Parses content sections from the raw HTML of a decision or a motion.
 *
 * The result is stored in field_decision_content_parsed and
 * field_decision_motion_parsed. The fields are only used as the source of
 * decision_content and decision_motion in the decisions search index. Decision
 * pages are rendered from the raw HTML, see Decision::parseContent().
 *
 * @todo Remove the parsed fields, since they only duplicate the raw HTML:
 *   - Add a Search API processor that provides decision_content and
 *     decision_motion by parsing the raw HTML when a decision is indexed.
 *
 * Example:
 *
 * @code
 *  process:
 *    field_decision_motion_parsed/value:
 *      plugin: ahjo_decision_content
 *      source: motion
 * @endcode
 */
#[MigrateProcess('ahjo_decision_content')]
final class DecisionContent extends ProcessPluginBase {

  /**
   * Tags that are kept in the content.
   */
  private const array ALLOWED_TAGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'p'];

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): ?string {
    return is_string($value) ? self::parse($value) : NULL;
  }

  /**
   * Parses content sections from raw HTML.
   *
   * @param string $html
   *   Raw HTML of a decision or a motion.
   *
   * @return string|null
   *   Content sections, or NULL if the document has no text content.
   */
  public static function parse(string $html): ?string {
    if ($html === '') {
      return NULL;
    }

    $dom = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $content = '';

    // If there are no content sections (confidential data), use title instead.
    foreach (['.SisaltoSektio', '.AsiaOtsikko'] as $selector) {
      foreach ($dom->querySelectorAll($selector) as $section) {
        $content .= $dom->saveHtml($section);
      }

      if ($content !== '') {
        break;
      }
    }

    $content = strip_tags($content, self::ALLOWED_TAGS);

    return $content === '' ? NULL : $content;
  }

}
