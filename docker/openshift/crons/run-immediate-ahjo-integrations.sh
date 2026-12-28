#!/bin/bash

while true
do
  echo "Reset single migrations"
  drush migrate-reset-status ahjo_meetings:single
  drush migrate-reset-status ahjo_cases:single
  drush migrate-reset-status ahjo_decisions:single
  drush migrate-reset-status ahjo_motions
  echo "Running Ahjo API callback queue: $(date)"
  drush queue:run ahjo_api_subscriber_queue --time-limit=240 -v
  drush queue:run 'Drupal\paatokset_ahjo_api\Plugin\QueueWorker\DecisionRemovedQueueWorker' --time-limit=240
  echo "Importing motions for updated meetings: $(date)"
  drush queue:run ahjo_api_motion_queue --time-limit=240 -v
  drush ahjo-proxy:parse-decision-content --limit=100 -v
  if [ ${APP_ENV} = 'production' ] || [ ${APP_ENV} = 'staging' ]; then
    echo "Updating decision and motion data: $(date)"
    drush ahjo-proxy:update-decisions -v
    drush ahjo-proxy:update-decisions --logic=uniqueid --limit=20 -v
    drush ahjo-proxy:update-decisions --logic=outdated --limit=100 -v
  fi
  # Sleep for 4 minutes.
  sleep 240
done
