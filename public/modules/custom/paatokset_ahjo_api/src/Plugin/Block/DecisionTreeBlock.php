<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\paatokset_ahjo_api\Entity\Policymaker;
use Drupal\paatokset_ahjo_api\Entity\PolicymakerId;

/**
 * Provides Decision tree Block.
 */
#[Block(
  id: 'decision_tree',
  admin_label: new TranslatableMarkup('Paatokset decision tree'),
  category: new TranslatableMarkup('Paatokset custom blocks'),
)]
final class DecisionTreeBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a new instance.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritDoc}
   */
  public function build(): array {
    $cache = new CacheableMetadata();

    $config = $this->configFactory->get('paatokset_ahjo_api.default_texts');
    $cache->addCacheableDependency($config);

    $nodes = $this->entityTypeManager->getStorage('node')->loadByProperties([
      'type' => 'policymaker',
      'status' => 1,
      'field_policymaker_id' => [
        PolicymakerId::CityBoard->value,
        PolicymakerId::CityCouncil->value,
      ],
    ]);

    $policymakers = [];
    foreach ($nodes as $policymaker) {
      $policymaker = $this->entityRepository->getTranslationFromContext($policymaker);
      assert($policymaker instanceof Policymaker);
      $policymakers[$policymaker->getPolicymakerId()] = $policymaker;
      $cache->addCacheableDependency($policymaker);
    }

    $build = [
      '#theme' => 'decision_tree',
      '#decision_process' => [
        [
          'title' => $this->t('Initiation', options: ['context' => 'Decision tree']),
        ],
        [
          'title' => $this->t('Committees and Boards', options: ['context' => 'Decision tree']),
          'link' => $config->get('committees_boards_url') ?: '/fi/paattajat',
        ],
        [
          'title' => $this->t('City board', options: ['context' => 'Decision tree']),
          'link' => ($policymakers[PolicymakerId::CityBoard->value] ?? NULL)?->toUrl()->toString(),
        ],
        [
          'title' => $this->t('City council', options: ['context' => 'Decision tree']),
          'link' => ($policymakers[PolicymakerId::CityCouncil->value] ?? NULL)?->toUrl()->toString(),
        ],
        [
          'title' => $this->t('Implementation', options: ['context' => 'Decision tree']),
        ],
      ],
      '#decisionmaker_process' => [
        [
          'title' => $this->t('Initiation', options: ['context' => 'Decision tree']),
        ],
        [
          'title' => $this->t('Public official decision', options: ['context' => 'Decision tree']),
          'link' => $config->get('office_holders_url') ?: '/fi/paattajat',
        ],
        [
          'title' => $this->t('Implementation', options: ['context' => 'Decision tree']),
        ],
      ],
      '#attributes' => [
        'class' => ['decision-tree'],
      ],
    ];

    $cache->applyTo($build);

    return $build;
  }

}
