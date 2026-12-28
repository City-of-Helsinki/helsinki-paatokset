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
   *
   * @return string|null
   *   Content sections, or NULL if the document has no text content.
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): ?string {
    if (!is_string($value) || $value === '') {
      return NULL;
    }

    $dom = HTMLDocument::createFromString($value, LIBXML_NOERROR);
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
