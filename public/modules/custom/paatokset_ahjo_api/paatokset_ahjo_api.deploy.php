<?php

/**
 * @file
 * Deploy hooks for Ahjo API module.
 */

declare(strict_types=1);

use Drupal\node\NodeInterface;
use Drupal\paatokset_ahjo_api\Plugin\migrate\process\DecisionContent;

/**
 * UHF-12096: Fill missing parsed content of decisions and motions.
 *
 * The removed motion import did not set the parsed fields. Nodes that already
 * have parsed content are not changed.
 *
 * @param array<string, mixed> $sandbox
 *   Batch sandbox.
 */
function paatokset_ahjo_api_deploy_0001_parse_decision_content(array &$sandbox): string {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $fields = ['field_decision_content', 'field_decision_motion'];

  if (!isset($sandbox['ids'])) {
    $ids = [];
    foreach ($fields as $field) {
      $ids += array_flip($storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('type', 'decision')
        ->condition($field, '', '<>')
        ->notExists("{$field}_parsed")
        ->execute());
    }

    $sandbox['ids'] = array_keys($ids);
    $sandbox['total'] = count($ids);
    $sandbox['updated'] = 0;
  }

  $ids = array_splice($sandbox['ids'], 0, 50);
  foreach ($storage->loadMultiple($ids) as $node) {
    assert($node instanceof NodeInterface);
    $changed = FALSE;

    foreach ($fields as $field) {
      if ($node->get($field)->isEmpty() || !$node->get("{$field}_parsed")->isEmpty()) {
        continue;
      }

      // Some documents do not have any content, for example, if the decision is
      // confidential.
      if ($content = DecisionContent::parse($node->get($field)->value)) {
        $node->set("{$field}_parsed", ['value' => $content, 'format' => 'full_html']);
        $changed = TRUE;
      }
    }

    if ($changed) {
      $node->save();
      $sandbox['updated']++;
    }
  }
  $storage->resetCache($ids);

  $sandbox['#finished'] = $sandbox['ids'] ? 1 - count($sandbox['ids']) / $sandbox['total'] : 1;

  return "Parsed content of {$sandbox['updated']} / {$sandbox['total']} decisions.";
}
