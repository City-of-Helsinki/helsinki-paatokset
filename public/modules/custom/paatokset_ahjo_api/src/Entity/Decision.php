<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Entity;

use Drupal\Component\Utility\Html;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\helfi_api_base\Ahjo\OrganizationType;
use Drupal\node\Entity\Node;
use Drupal\paatokset_ahjo_api\Decisions\DecisionParser;
use Drupal\paatokset_ahjo_api\Decisions\DTO\SignerRole;

/**
 * Bundle class for decisions.
 */
class Decision extends Node implements AhjoUpdatableInterface, ConfidentialityInterface {

  /**
   * Memoized result for self::getAllDecisions().
   */
  private ?CaseBundle $case = NULL;

  /**
   * Get diary (case) number.
   */
  public function getDiaryNumber(): string {
    return $this->get('field_diary_number')->getString();
  }

  /**
   * Get decision native id.
   */
  public function getNativeId(): ?string {
    return $this->get('field_decision_native_id')->value;
  }

  /**
   * Normalizes an Ahjo GUID to the braced form used in storage.
   *
   * Strips non-printable characters and ensures the value is wrapped in curly
   * braces, matching how decision native and series IDs are stored in
   * field_decision_native_id / field_decision_series_id. Use this when
   * building entity queries against those fields.
   *
   * This is the inverse of self::getNormalizedNativeId(), which strips the
   * braces for use in URLs.
   *
   * @param string $id
   *   Raw native or series id (e.g. from a callback payload or route param).
   *
   * @return string
   *   The id wrapped in curly braces.
   */
  public static function bracketNativeId(string $id): string {
    $id = preg_replace('/[^\p{L}\p{N}\p{P}\p{S}\p{Z}]/u', '', $id) ?? '';

    if (!str_starts_with($id, '{')) {
      $id = '{' . $id;
    }

    if (!str_ends_with($id, '}')) {
      $id .= '}';
    }

    return $id;
  }

  /**
   * Get normalized decision native id.
   *
   * Removes brackets from native ID and converts to lowercase.
   * Maybe the migration should do this, since only the UUID looking
   * parts are used, and we are doing a bunch of conversions all over
   * the place?
   */
  public function getNormalizedNativeId(): ?string {
    $nativeId = $this->getNativeId();

    if ($nativeId) {
      return strtolower(str_replace(['{', '}'], '', $nativeId));
    }

    return NULL;
  }

  /**
   * {@inheritDoc}
   */
  public function getAhjoId(): string {
    return $this->getNormalizedNativeId();
  }

  /**
   * {@inheritDoc}
   */
  public function getProxyUrl(): Url {
    return Url::fromRoute('paatokset_ahjo_proxy.decisions_single', [
      'id' => $this->getNormalizedNativeId(),
    ]);
  }

  /**
   * {@inheritDoc}
   */
  public static function getAhjoEndpoint(): string {
    return 'decisions';
  }

  /**
   * Gets decision maker org name that is stored in decision record.
   */
  public function getDecisionMakerOrgName(): ?string {
    if (!$this->get('field_dm_org_name')->isEmpty()) {
      return $this->get('field_dm_org_name')->value;
    }

    return NULL;
  }

  /**
   * Get meeting URL for selected decision.
   *
   * @todo This should use Drupal Links & Route Provider system.
   * Revisit this if these are converted to custom entities.
   * https://www.drupal.org/docs/drupal-apis/entity-api/introduction-to-entity-api-in-drupal-8#s-links-route-provider
   *
   * @return \Drupal\Core\Url|null
   *   Meeting URL, if found.
   */
  public function getDecisionMeetingLink(): ?Url {
    if (!$meetingId = $this->get('field_meeting_id')->value) {
      \Drupal::service('logger.channel.paatokset_ahjo_api')->warning('Decision @id has no meeting ID.', [
        '@id' => $this->id(),
      ]);

      return NULL;
    }

    $meetings = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadByProperties([
        'type' => 'meeting',
        'field_meeting_id' => $meetingId,
      ]);

    if ($meeting = array_first($meetings)) {
      assert($meeting instanceof Meeting);
      return $meeting->getMinutesUrl();
    }

    return NULL;
  }

  /**
   * Get formatted section label for decision, including agenda point.
   *
   * @return string|null|\Drupal\Core\StringTranslation\TranslatableMarkup
   *   Formatted section label, if possible to generate.
   */
  public function getFormattedDecisionSection(): string|null|TranslatableMarkup {
    if ($this->get('field_decision_section')->isEmpty()) {
      return NULL;
    }

    $section = $this->get('field_decision_section')->value;

    if ($this->get('field_decision_record')->isEmpty()) {
      return '§ ' . $section;
    }

    $data = json_decode($this->get('field_decision_record')->value, TRUE);

    if (!empty($data) && isset($data['AgendaPoint'])) {
      $section = $section . ' §';
      return new TranslatableMarkup('Case @point. / @section', [
        '@point' => $data['AgendaPoint'],
        '@section' => $section,
      ]);
    }

    return '§ ' . $section;
  }

  /**
   * Get decision attachments.
   *
   * @return array
   *   Array of links.
   */
  public function getAttachments(): array {
    $attachments = [];
    foreach ($this->get('field_decision_attachments') as $field) {
      /** @var \Drupal\Core\Field\FieldItemInterface $field */
      $data = json_decode($field->getString(), TRUE);

      $number = NULL;
      if (isset($data['AttachmentNumber'])) {
        $number = $data['AttachmentNumber'] . '. ';
      }

      $title = $data['Title'] ?? NULL;
      $publicity_class = $data['PublicityClass'] ?? NULL;
      $file_url = $data['FileURI'] ?? NULL;

      // If all relevant info is empty, do not display attachment.
      if (empty($publicity_class) && empty($title) && empty($file_url)) {
        $title = new TranslatableMarkup("There's an error with this attachment. We are resolving the issue as soon as possible.");
        $publicity_class = 'error';
      }
      // Override title if attachment is not public.
      elseif ($publicity_class !== 'Julkinen') {
        if (!empty($data['SecurityReasons'])) {
          $title = new TranslatableMarkup('Confidential: @reasons', [
            '@reasons' => implode(', ', $data['SecurityReasons']),
          ]);
        }
        else {
          $title = new TranslatableMarkup('Confidential');
        }
      }

      $attachments[] = [
        'number' => $number,
        'file_url' => $file_url,
        'title' => $title,
        'publicity_class' => $publicity_class,
      ];
    }

    if (!empty($attachments)) {
      $publicity_reason = \Drupal::config('paatokset_ahjo_api.default_texts')->get('non_public_attachments_text.value');
      return [
        'items' => $attachments,
        'publicity_reason' => ['#markup' => $publicity_reason],
      ];
    }

    return [];
  }

  /**
   * Get voting results as array for selected decision.
   *
   * @return array|null
   *   Array with voting results or NULL.
   */
  public function getVotingResults(): ?array {
    if ($this->get('field_voting_results')->isEmpty()) {
      return NULL;
    }

    $vote_results = [];
    $types = ['Ayes', 'Noes', 'Blank', 'Absent'];

    foreach ($this->get('field_voting_results') as $row) {
      /** @var \Drupal\Core\Field\FieldItemInterface $row */
      $grouped_by_party = [];
      $results = [];
      $json = json_decode($row->getString());
      foreach ($types as $type) {

        if (empty($json->{$type})) {
          continue;
        }

        // Set accordion for each vote type.
        $results[$type] = $json->{$type};

        if (empty($json->{$type}->Voters)) {
          continue;
        }

        // Collate votes by council group and type.
        foreach ($json->{$type}->Voters as $voter) {
          if (empty($voter->CouncilGroup)) {
            $voter->CouncilGroup = (string) new TranslatableMarkup('No council group');
          }

          if (!isset($grouped_by_party[$voter->CouncilGroup])) {
            $grouped_by_party[$voter->CouncilGroup] = [
              'Name' => $voter->CouncilGroup,
              'Ayes' => 0,
            ];
          }
          if (!isset($grouped_by_party[$voter->CouncilGroup][$type])) {
            $grouped_by_party[$voter->CouncilGroup][$type] = 1;
          }
          else {
            $grouped_by_party[$voter->CouncilGroup][$type]++;
          }
        }
      }

      usort($grouped_by_party, function ($a, $b) {
        return strcmp($a['Name'], $b['Name']);
      });

      usort($grouped_by_party, function ($a, $b) {
        return $b['Ayes'] - $a['Ayes'];
      });

      $vote_results[] = [
        'accordions' => $results,
        'by_party' => $grouped_by_party,
      ];
    }

    return $vote_results;
  }

  /**
   * Get active decision's PDF file URI from record of minutes field.
   *
   * @return string|null
   *   URL for PDF.
   */
  public function getDecisionPdf(): ?string {
    // Check public official and trustee decisions for minutes PDF URI first.
    if ($minutes_file_uri = $this->getMinutesPdf()) {
      return $minutes_file_uri;
    }

    if ($this->get('field_decision_record')->isEmpty()) {
      return NULL;
    }

    $data = json_decode($this->get('field_decision_record')->value, TRUE);
    if (!empty($data) && isset($data['FileURI'])) {
      return $data['FileURI'];
    }

    return NULL;
  }

  /**
   * Returns true if the organization owning this decision is a trustee.
   */
  private function organizationIsTrustee(): bool {
    return in_array($this->get('field_organization_type')->value, OrganizationType::TRUSTEE_TYPES);
  }

  /**
   * Get active decisions Minutes PDF file URI.
   *
   * @return string|null
   *   URL for PDF.
   */
  private function getMinutesPdf(): ?string {
    // Check decision org type first.
    if (!$this->organizationIsTrustee()) {
      return NULL;
    }

    if ($this->get('field_decision_minutes_pdf')->isEmpty()) {
      return NULL;
    }

    $data = json_decode($this->get('field_decision_minutes_pdf')->value, TRUE);
    if (!empty($data) && isset($data['FileURI'])) {
      return $data['FileURI'];
    }
    return NULL;
  }

  /**
   * Get related case.
   */
  public function getCase(): ?CaseBundle {
    if (isset($this->case)) {
      return $this->case;
    }

    $diaryNumber = $this->getDiaryNumber();

    if (!$diaryNumber) {
      return NULL;
    }

    $cases = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadByProperties([
        'status' => 1,
        'type' => 'case',
        'field_diary_number' => $diaryNumber,
      ]);

    if (empty($cases)) {
      return NULL;
    }

    $case = reset($cases);
    assert($case instanceof CaseBundle);

    return $this->case = $case;
  }

  /**
   * Get main heading either from case or decision node.
   *
   * @return string|null
   *   Main heading or NULL if neither case nor decision have been set.
   */
  public function getDecisionHeading(): ?string {
    if (!$this->get('field_decision_case_title')->isEmpty()) {
      return $this->get('field_decision_case_title')->value;
    }

    if (!$this->get('field_full_title')->isEmpty()) {
      return $this->get('field_full_title')->value;
    }

    return $this->label();
  }

  /**
   * Gets policymaker id.
   */
  public function getPolicymakerId(): ?string {
    return $this->get('field_policymaker_id')->value;
  }

  /**
   * {@inheritdoc}
   */
  protected function getListCacheTagsToInvalidate(): array {
    $tags = parent::getListCacheTagsToInvalidate();

    // Adding new decision invalidates case cache.
    // This allows updating a list of decisions on the
    // case page as new decisions are added.
    if ($diaryNumber = $this->getDiaryNumber()) {
      $tags[] = CaseBundle::getCaseCacheTag($diaryNumber);
    }

    // If the decision was moved to another case, the
    // list of decisions on the old case changes too.
    $original = $this->getOriginal();
    if ($original instanceof self && ($diaryNumber = $original->getDiaryNumber())) {
      $tags[] = CaseBundle::getCaseCacheTag($diaryNumber);
    }

    if ($meetingId = $this->get('field_meeting_id')->value) {
      $tags[] = 'meeting:' . $meetingId;
    }

    if ($policymakerId = $this->getPolicymakerId()) {
      $tags[] = 'decision_pm:' . $policymakerId;
    }

    return array_values(array_unique($tags));
  }

  /**
   * Get policymaker.
   */
  public function getPolicymaker(string $langcode): ?Policymaker {
    $policymaker_id = $this->getPolicymakerId();
    if (!$policymaker_id) {
      return NULL;
    }

    $policymakers = \Drupal::entityTypeManager()
      ->getStorage('node')
      ->loadByProperties([
        'status' => 1,
        'type' => 'policymaker',
        'field_policymaker_id' => $policymaker_id,
      ]);

    if (empty($policymakers)) {
      return NULL;
    }

    $policymaker = reset($policymakers);
    assert($policymaker instanceof Policymaker);

    if ($policymaker->hasTranslation($langcode)) {
      return $policymaker->getTranslation($langcode);
    }

    return $policymaker;
  }

  /**
   * Return TRUE if decision content should be hidden.
   */
  public function hideContent(): bool {
    return (bool) $this->get('field_hide_decision_content')->value;
  }

  /**
   * Return decision content DOM.
   *
   * @return \DOMDocument|null
   *   Return NULL if the decision content is empty.
   */
  private function getDecisionContent(): \DOMDocument|NULL {
    $content = $this->get('field_decision_content')->value;

    if (empty($content)) {
      return NULL;
    }

    return Html::load($content);
  }

  /**
   * Get decision issued time.
   *
   * Decision does not have an issued date if it does not have
   * a case number or if it is a motion (decision content) is
   * empty.
   */
  public function getIssuedTime(): ?\DateTimeImmutable {
    $has_case_id = !$this->get('field_diary_number')->isEmpty();
    $has_decision = !$this->get('field_decision_content')->isEmpty();

    if ($has_case_id && $has_decision && !$this->get('field_decision_date')->isEmpty()) {
      return new \DateTimeImmutable(
        $this->get('field_decision_date')->value,
        // API returns dates in the local timezone, but the migration
        // converts them to UTC. In our database, all dates are stored
        // in UTC.
        new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE)
      );
    }

    return NULL;
  }

  /**
   * Parse decision content and motion data from HTML.
   *
   * @return array
   *   Render arrays.
   */
  public function parseContent(): array {
    if ($this->hideContent()) {
      $hidden_decisions_text = \Drupal::config('paatokset_ahjo_api.default_texts')->get('hidden_decisions_text.value');
      return [
        'message' => [
          '#prefix' => '<div class="issue__hidden-message">',
          '#suffix' => '</div>',
          '#markup' => $hidden_decisions_text,
        ],
      ];
    }

    $has_decision = !$this->get('field_decision_content')->isEmpty();

    // Parse content from decision HTML. If the
    // decision is not set, use motion content instead.
    $content = $this->get('field_decision_content')->value ?? $this->get('field_decision_motion')->value;
    $parser = DecisionParser::parse($content);
    $motion = DecisionParser::parse($this->get('field_decision_motion')->value);

    // The class is used to leave the lists of voters out of embeddings.
    // @see all.settings.php
    $parser->markVoteLists();
    $motion->markVoteLists();

    $output = [];

    // Inject a link that opens voting results accordion.
    if ($has_decision) {
      $voting_results = $parser->xpath->query("//*[contains(@class, 'aanestykset')]");

      foreach ($voting_results as $voting_result) {
        $voting_link_paragraph = $parser->dom->createElement('p');
        $voting_link_a = $parser->dom->createElement('a', (string) new TranslatableMarkup('See table with voting results'));
        $voting_link_a->setAttribute('href', '#voting-results-accordion');
        $voting_link_a->setAttribute('id', 'open-voting-results');
        $voting_link_paragraph->appendChild($voting_link_a);
        $voting_result->appendChild($voting_link_paragraph);
      }
    }

    // Main decision content sections.
    if ($main_content = $parser->getMainContent()) {
      $output['main'] = [
        '#type' => 'processed_text',
        '#format' => 'decision_html',
        '#text' => $main_content,
      ];
    }

    // Motion content sections.
    // If decision content is empty, motion is printed as the main content.
    // Otherwise, add motion content as accordions.
    if ($has_decision) {
      foreach ($motion->getSections() as $section) {
        $output['accordions'][] = [
          'heading' => $section->heading,
          'content' => [
            '#type' => 'processed_text',
            '#format' => 'full_html',
            '#text' => $section->content,
          ],
        ];
      }
    }

    // To be decided in this meeting.
    if ($modificationInfo = $motion->getModificationInfo()) {
      $output['decided_in_this_meeting'] = [
        '#markup' => $modificationInfo,
      ];
    }

    // More information.
    if ($moreInfo = $parser->getMoreInfoDetails()) {
      $output['more_info'] = $moreInfo;
    }

    // Signature information.
    if ($this->organizationIsTrustee()) {
      $signatureInfo = $parser->getSignatureInfo();
      if ($chairman = $signatureInfo?->getSigner(SignerRole::CHAIRMAN)) {
        $output['signature_info'] = $chairman;
      }
    }

    // Presenter information.
    if ($presenterInfo = $parser->getPresenterInfo()) {
      $output['presenter_info'] = $presenterInfo;
    }

    // Decision history.
    $history = $this->get('field_decision_history')->value;
    if (!empty($history)) {
      $history_dom = new \DOMDocument();
      @$history_dom->loadHTML($history);
      $history_xpath = new \DOMXPath($history_dom);

      $decision_history = $history_xpath->query("//*[contains(@class, 'paatoshistoria')]");
      if ($decision_history->length > 0) {
        $decision_history_content = $this->getDecisionHistoryHtmlContent($decision_history);

        $output['accordions'][] = [
          'heading' => new TranslatableMarkup('Decision history'),
          'content' => [
            // The class is used to leave the history out of embeddings.
            // @see all.settings.php
            '#prefix' => '<div class="issue__decision-history">',
            '#suffix' => '</div>',
            '#type' => 'processed_text',
            '#format' => 'decision_html',
            '#text' => $decision_history_content,
          ],
        ];
      }
    }

    // Appeal information. Only display for decisions (if content is available).
    if ($has_decision && $appealInfo = $parser->getAppealInfo()) {
      $output['appeal_info'] = [
        '#type' => 'processed_text',
        '#format' => 'decision_html',
        '#text' => $appealInfo,
      ];
    }

    return $output;
  }

  /**
   * Get HTML content for decision history.
   *
   * @param \DOMNodeList $list
   *   Xpath query results.
   *
   * @return string|null
   *   HTML content as string, or NULL if content is empty.
   */
  private function getDecisionHistoryHtmlContent(\DOMNodeList $list): ?string {
    $output = NULL;

    if ($list->length < 1) {
      return NULL;
    }

    foreach ($list as $item) {
      if (!$item instanceof \DOMElement) {
        continue;
      }

      // Skip over any empty elements.
      if (empty($item->nodeValue)) {
        continue;
      }

      // Skip over H1 elements.
      if ($item->nodeName === 'h1') {
        continue;
      }

      // Skip over diary number field.
      if ($item->getAttribute('class') === 'DnroTmuoto') {
        continue;
      }

      if ($item->nodeName === 'h2') {
        $output .= '<h4 class="decision-history-title">' . $item->nodeValue . '</h4>';
      }
      elseif ($item->nodeName === 'h3') {
        $output .= '<h5 class="decision-history-title">' . $item->nodeValue . '</h5>';
      }
      elseif ($item->getAttribute('class') === 'SisaltoSektio' || $item->getAttribute('class') === 'paatoshistoria') {
        $output .= $this->getDecisionHistoryHtmlContent($item->childNodes);
      }
      else {
        $output .= $item->ownerDocument->saveHTML($item);
      }
    }

    return $output;
  }

  /**
   * {@inheritdoc}
   */
  public function isConfidential(): bool {
    // Confidentiality is encoded into the HTML document.
    return $this->getConfidentialityReason() !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getConfidentialityReason(): string|null {
    if (!$dom = $this->getDecisionContent()) {
      return NULL;
    }

    $xpath = new \DOMXPath($dom);
    $elements = $xpath->query("//*[contains(@class, 'SalassapidonPerustelut')]");

    if ($elements->length <= 0) {
      return NULL;
    }

    // Extract the text within parentheses from each element.
    return implode(', ', array_filter(array_map(
      static function ($element) {
        if (preg_match('/\((.*)\)[^)]*/', $element->textContent, $matches)) {
          return $matches[1];
        }

        return NULL;
      },
      iterator_to_array($elements->getIterator())
    )));
  }

}
