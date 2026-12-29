<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\migrate\process;

use Drupal\Component\Utility\Unicode;
use Drupal\migrate\Attribute\MigrateProcess;
use Drupal\migrate\MigrateException;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Truncates text at a word boundary and adds an ellipsis.
 *
 * Available configuration keys:
 * - source: Text to truncate.
 * - length: (optional) Maximum length, including the ellipsis. Defaults to 255.
 *
 * Example:
 *
 * @code
 *  process:
 *    title:
 *      plugin: ahjo_truncate
 *      source: title
 * @endcode
 */
#[MigrateProcess('ahjo_truncate')]
final class TruncateText extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property): string {
    if (!is_scalar($value)) {
      throw new MigrateException(sprintf('Cannot truncate %s: expected text, got %s.', $destination_property, get_debug_type($value)));
    }

    return Unicode::truncate((string) $value, $this->configuration['length'] ?? 255, TRUE, TRUE);
  }

}
