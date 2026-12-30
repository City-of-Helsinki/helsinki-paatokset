<?php

/**
 * @file
 * Contains site specific overrides.
 */

$settings['http_client_config']['timeout'] = 240;
ini_set('default_socket_timeout', 240);

// Sentry DSN for React.
$config['paatokset_search.settings']['sentry_dsn_react'] = getenv('SENTRY_DSN_REACT');

// Search operator guide node id.
$config['paatokset_search.settings']['operator_guide_node_id'] = getenv('OPERATOR_GUIDE_NODE_ID');

$config['paatokset_ahjo_api.settings']['ahjo_endpoint'] = 'https://ahjo.hel.fi:9802/ahjorest/v1/';

// Site-specific additions to helfi_search.settings:ignored_classes.
$settings['helfi_search_additional_ignored_classes'] = [
  'policymaker-members',
  // Share links.
  'social-media',
  // Decision page: case and section numbers. These would be repeated as
  // context in every chunk.
  'issue-content__indices',
  // Decision page: navigation, process history dropdown and PDF link.
  'issue__decision-navigation__wrapper',
  'issue-dropdown',
  'issue__pdf',
  // Tables of votes by person and by political group.
  'issue__voting-results',
  // Votes in the decision text: proposals, lists of voters and outcomes. The
  // class comes from Ahjo.
  'aanestykset',
  // Copies of earlier decisions. These are indexed as their own documents,
  // except for some decisions made before 2019 that are not on the site.
  'issue__decision-history',
  // Appeal instructions are nearly identical in every decision.
  'issue__appeal-info',
  // Names, phone numbers and email addresses of the contact persons.
  'issue__more-info__container',
  // Standard texts about attachments that are not published.
  'issue__attachment__info',
  'issue__attachment__reason',
];

// AD role mapping.
$config['openid_connect.client.tunnistamo']['settings']['ad_roles'] = [
  [
    'ad_role' => 'Drupal_Helfi_kaupunkitaso_paakayttajat',
    'roles' => ['admin'],
  ],
  [
    'ad_role' => 'Drupal_Helfi_Paatokset_sisallontuottajat_laaja',
    'roles' => ['editor'],
  ],
  [
    'ad_role' => 'Drupal_Helfi_Paatokset_sisallontuottajat_suppea',
    'roles' => ['content_producer'],
  ],
  [
    'ad_role' => '947058f4-697e-41bb-baf5-f69b49e5579a',
    'roles' => ['super_administrator'],
  ],
];

$config['helfi_api_base.api_accounts']['vault'][] = [
  'id' => 'allu',
  'plugin' => 'json',
  'data' => json_encode([
    'username' => getenv('ALLU_USERNAME'),
    'password' => getenv('ALLU_PASSWORD'),
  ]),
];

$config['paatokset_ahjo_api.settings']['proxy_api_key'] = getenv('LOCAL_PROXY_API_KEY');

if (getenv('ALLU_BASE_URL')) {
  $config['paatokset_allu.settings']['base_url'] = getenv('ALLU_BASE_URL');
}

if ($ahjo_webhook_secret = getenv('AHJO_WEBHOOK_SECRET')) {
  $config['helfi_api_base.api_accounts']['accounts'][] = [
    'username' => 'ahjo-webhook',
    'password' => $ahjo_webhook_secret,
    'api_key' => $ahjo_webhook_secret,
    'roles' => ['elevated_api_user'],
  ];
}

$additionalEnvVars = [
  'ALLU_USERNAME',
  'ALLU_PASSWORD',
  'DRUPAL_PUBSUB_VAULT',
  'DRUPAL_VARNISH_HOST',
  'DRUPAL_VARNISH_PORT',
  'REDIS_HOST',
  'REDIS_PORT',
  'REDIS_PASSWORD',
  'TUNNISTAMO_CLIENT_ID',
  'TUNNISTAMO_CLIENT_SECRET',
  'TUNNISTAMO_ENVIRONMENT_URL',
  'SENTRY_DSN',
  'SENTRY_ENVIRONMENT',
  // Project specific variables.
  'DRUPAL_REVERSE_PROXY_ADDRESS|AHJO_PROXY_BASE_URL',
  'LOCAL_PROXY_API_KEY',
  'ELASTICSEARCH_URL',
  'ELASTIC_USER',
  'ELASTIC_PASSWORD',
  'SENTRY_DSN_REACT',
  'OPERATOR_GUIDE_NODE_ID',
];

foreach ($additionalEnvVars as $var) {
  $preflight_checks['environmentVariables'][] = $var;
}
