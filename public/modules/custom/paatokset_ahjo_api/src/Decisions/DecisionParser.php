<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\Decisions;

use Drupal\Component\Utility\Html;
use Drupal\paatokset_ahjo_api\Decisions\DTO\MoreInfoDetails;
use Drupal\paatokset_ahjo_api\Decisions\DTO\PresenterInfo;
use Drupal\paatokset_ahjo_api\Decisions\DTO\SisaltoSection;
use Drupal\paatokset_ahjo_api\Decisions\DTO\SignatureInfo;
use Drupal\paatokset_ahjo_api\Decisions\DTO\Signer;
use Drupal\paatokset_ahjo_api\Decisions\DTO\SignerRole;

/**
 * Parser for decision HTML content.
 */
readonly class DecisionParser {

  /**
   * Class added to paragraphs that list how each member voted.
   *
   * @see self::markVoteLists()
   */
  public const string VOTE_LIST_CLASS = 'issue__vote-list';

  /**
   * XPath object.
   */
  public \DOMXPath $xpath;

  private function __construct(
    public \DOMDocument $dom,
  ) {
    $this->xpath = new \DOMXPath($this->dom);
  }

  /**
   * Parse decision HTML content.
   *
   * The HTML content can be NULL if the decision is not set yet. If so, the
   * parser uses an empty DOMDocument. No results will be returned in this case.
   */
  public static function parse(string|NULL $html): self {
    return new self($html ? Html::load($html) : new \DOMDocument());
  }

  /**
   * Get main content sections.
   *
   * The main content is presented in the following format:
   *
   * ```
   * <section class="SisaltoSektioToisto">
   *   <div class="SisaltoSektio">
   *     <h3 class="SisaltoOtsikko">Päätös</h3>
   *     <p>Kaupunginhallitus päätti panna asian pöydälle.</p>
   *   </div>
   *   <div class="SisaltoSektio">
   *     ...arbitrary HTML content...
   *   </div>
   * </section>
   * ```
   *
   * The legacy format does not have the `SisaltoSektioToisto` wrapper.
   *
   * @return string|null
   *   HTML content of the main sections, or NULL if not found.
   */
  public function getMainContent(): ?string {
    // Try new format first: query the wrapper element.
    $wrapper = $this->xpath->query("//*[contains(@class, 'SisaltoSektioToisto')]");
    if ($wrapper->length > 0) {
      return $wrapper->item(0)->ownerDocument->saveHTML($wrapper->item(0));
    }

    // Fall back to legacy format: query individual sections.
    $sections = $this->xpath->query("//*[contains(@class, 'SisaltoSektio')]");
    if ($sections->length === 0) {
      return NULL;
    }

    $content = '';
    foreach ($sections as $section) {
      $content .= $section->ownerDocument->saveHTML($section);
    }

    return $content ?: NULL;
  }

  /**
   * Add a class to paragraphs that list how each member voted.
   *
   * The lists do not have any class names in Ahjo HTML:
   *
   * ```
   * <p>Jaa-äänet: 2<br>Aku Ankka, Roope Ankka</p>
   * <p>Ei-äänet: 1<br>Mikki Hiiri</p>
   * <p>Tyhjä: 0</p>
   * <p>Poissa: 0</p>
   * ```
   */
  public function markVoteLists(): void {
    foreach ($this->xpath->query('//p') ?: [] as $paragraph) {
      if (
        $paragraph instanceof \DOMElement &&
        preg_match('/^\s*(Jaa-äänet|Ei-äänet|Tyhjä|Poissa|Ja-röster|Nej-röster|Blanka|Frånvarande)\s*:\s*\d/iu', $paragraph->textContent)
      ) {
        $paragraph->setAttribute('class', trim($paragraph->getAttribute('class') . ' ' . self::VOTE_LIST_CLASS));
      }
    }
  }

  /**
   * Get signature information (decisionmaker).
   *
   * ```
   * <section class="SahkoinenAllekirjoitusSektio">
   *   <p class="SahkoisestiAllekirjoitettuTeksti">Allekirjoitettu.</p>
   *   <p>
   *     <div class="Puheenjohtajanimi">Aku Ankka</div>
   *     <div class="Puheenjohtajaotsikko">tehtävänimike</div>
   *   </p>
   *   <p>
   *     <div class="Poytakirjanpitajanimi">Roope Ankka</div>
   *     <div class="Poytakirjanpitajaotsikko">tehtävänimike</div>
   *   </p>
   * </section>
   * ```
   *
   * In legacy format, the wrapper is div instead of section.
   *
   * @return \Drupal\paatokset_ahjo_api\Decisions\DTO\SignatureInfo|null
   *   Signature info, or NULL if not found.
   */
  public function getSignatureInfo(): ?SignatureInfo {
    $signers = [];

    foreach (SignerRole::cases() as $role) {
      $name = $this->xpath->query("//*[contains(@class, '{$role->getNameSelector()}')]");
      if ($name->length > 0) {
        $title = $this->xpath->query("//*[contains(@class, '{$role->getRoleSelector()}')]");
        $signers[$role->name] = new Signer(
          name: trim($name->item(0)->textContent),
          title: $title->length > 0 ? ucfirst(trim($title->item(0)->textContent)) : '',
        );
      }
    }

    return $signers ? new SignatureInfo($signers) : NULL;
  }

  /**
   * Get more info details.
   *
   * ```
   * phpcs:disable
   * <section class="Lisatiedot">
   *   <h3 class="LisatiedotOtsikko">Lisätiedot</h3>
   *   <p>
   *     <span class="LisatiedonantajanNimi">Etunimi Sukunimi</span>, <span class="LisatiedonantajanTitteli">Titteli</span><br>
   *     <span class="LisatiedotantajanPuhelinOtsikko">puhelin: </span><span class="LisatiedonantajanPuhelin">123 4567</span>, <span class="LisatiedonantajanSahkoposti">etunimi.sukunimi@hel.fi</span>
   *   </p>
   *   <p>
   *     <span class="LisatiedonantajanNimi">Toinen Henkilö</span>, ...
   *   </p>
   * </section>
   * phpcs:enable
   * ```
   *
   * The legacy format does not have all the class names present. We
   * need to support both until all decisions have been updated.
   *
   * Legacy format:
   * ...
   * <h3 class="LisatiedotOtsikko">Lisätiedot</h3>
   * <p>Etunimi Sukunimi, kaupunginsihteeri, puhelin: 09 310 12345
   * <div>etunimi.sukunimi@hel.fi</div>
   * </p>
   * <p>Toinen Henkilö, kaupunginsihteeri, puhelin: 09 310 12346
   * <div>toinen.henkilo@hel.fi</div>
   * </p>
   * ...
   *
   * @return \Drupal\paatokset_ahjo_api\Decisions\DTO\MoreInfoDetails[]
   *   Contacts in the order they appear in the document.
   */
  public function getMoreInfoDetails(): array {
    // Try the new format first.
    if ($result = $this->parseMoreInfoNewFormat()) {
      return $result;
    }

    // Fall back to legacy format parsing.
    // @todo re-fetch all decisions so we can remove the legacy parsing.
    return $this->parseMoreInfoLegacyFormat();
  }

  /**
   * Parse more info using the new format with class names.
   *
   * New format has specific class names on span elements:
   * - LisatiedonantajanNimi: name
   * - LisatiedonantajanTitteli: title
   * - LisatiedonantajanPuhelin: phone
   * - LisatiedonantajanSahkoposti: email.
   *
   * @return \Drupal\paatokset_ahjo_api\Decisions\DTO\MoreInfoDetails[]
   *   Contacts in the order they appear in the document.
   */
  private function parseMoreInfoNewFormat(): array {
    $result = [];

    // Each contact is rendered in its own paragraph.
    foreach ($this->xpath->evaluate("//p[.//*[contains(@class, 'LisatiedonantajanNimi')]]") as $block) {
      // Each field occurs at most once per paragraph.
      $name = trim((string) $this->xpath->evaluate("string(.//*[contains(@class, 'LisatiedonantajanNimi')])", $block));
      $title = trim((string) $this->xpath->evaluate("string(.//*[contains(@class, 'LisatiedonantajanTitteli')])", $block));
      $phone = trim((string) $this->xpath->evaluate("string(.//*[contains(@class, 'LisatiedonantajanPuhelin')])", $block));
      $email = trim((string) $this->xpath->evaluate("string(.//*[contains(@class, 'LisatiedonantajanSahkoposti')])", $block));

      $result[] = new MoreInfoDetails(
        name: $name,
        title: $title ? ucfirst($title) : '',
        phone: $phone !== '' ? $phone : NULL,
        email: $email !== '' ? $email : NULL,
      );
    }

    return $result;
  }

  /**
   * Parse more info using legacy format (without class names).
   *
   * @return \Drupal\paatokset_ahjo_api\Decisions\DTO\MoreInfoDetails[]
   *   Contacts in the order they appear in the document.
   */
  private function parseMoreInfoLegacyFormat(): array {
    $heading = $this->xpath->evaluate("//*[contains(@class, 'LisatiedotOtsikko')]")->item(0);
    if (!$heading) {
      return [];
    }

    $result = [];
    foreach (self::getLegacyMoreInfoGroups($heading) as $group) {
      if ($contact = self::parseLegacyMoreInfoGroup($group)) {
        $result[] = $contact;
      }
    }

    return $result;
  }

  /**
   * Split the legacy more info content into one chunk per contact.
   *
   * @param \DOMNode $heading
   *   The `LisatiedotOtsikko` heading.
   *
   * @return string[]
   *   HTML content of each contact.
   */
  private static function getLegacyMoreInfoGroups(\DOMNode $heading): array {
    $groups = [];

    $current_item = $heading;
    while ($current_item->nextSibling instanceof \DOMNode) {
      // Iterate over to next sibling. This skips the first one.
      $current_item = $current_item->nextSibling;

      if (!$current_item instanceof \DOMElement) {
        continue;
      }

      // H3 with a class is considered a breaking element.
      if ($current_item->nodeName === 'h3' && !empty($current_item->getAttribute('class'))) {
        break;
      }
      // More information section stops before the next section.
      if ($current_item->getAttribute('class') === 'SahkoinenAllekirjoitusSektio') {
        break;
      }

      // Strip empty nodes. Ahjo HTML seems to contain a lot of <p></p> tags.
      if (empty($current_item->nodeValue)) {
        continue;
      }

      if ($current_item->nodeName === 'p' || !$groups) {
        $groups[] = '';
      }

      $groups[array_key_last($groups)] .= $current_item->ownerDocument->saveHTML($current_item);
    }

    return $groups;
  }

  /**
   * Parse a single legacy format contact.
   */
  private static function parseLegacyMoreInfoGroup(string $html): ?MoreInfoDetails {
    // Replace all HTML tags with commas.
    $result = preg_replace('/<[^>]+>/', ',', $html);

    // Remove leading and trailing commas/spaces.
    $result = trim($result, ", \t\n\r\0\x0B");

    // Remove multiple subsequent commas and clean spacing.
    $result = preg_replace('/,+/', ',', $result);
    $result = preg_replace('/\s*,\s*/', ', ', $result);

    // Split into array.
    $parts = array_map('trim', explode(',', $result));

    if (empty($parts[0])) {
      return NULL;
    }

    // Make sure we have a phone number at index 2.
    $phone = NULL;
    if (isset($parts[2])) {
      // Strip non-digit characters from start and end, keep spaces between.
      $phone = preg_replace('/(?:^\D+)|(?:\D+$)/', '', $parts[2]);
      // Only keep phone if it has meaningful content.
      $phone = $phone !== '' ? $phone : NULL;
    }

    return new MoreInfoDetails(
      name: $parts[0],
      title: isset($parts[1]) ? ucfirst($parts[1]) : '',
      phone: $phone,
      email: $parts[3] ?? NULL,
    );
  }

  /**
   * Get content sections.
   *
   * Parses sections with class 'SisaltoSektio' from the HTML content.
   * Each section contains a heading (h3) and content.
   *
   * @return \Drupal\paatokset_ahjo_api\Decisions\DTO\SisaltoSection[]
   *   Array of sections.
   */
  public function getSections(): array {
    $sections = $this->xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' SisaltoSektio ')]");
    if ($sections->length < 1) {
      return [];
    }

    $output = [];
    foreach ($sections as $node) {
      if (!$node instanceof \DOMElement) {
        continue;
      }

      $headingNodes = $this->xpath->query(".//*[contains(@class, 'SisaltoOtsikko')]", $node);
      $heading = $headingNodes?->item(0)?->nodeValue;

      // Remove headings from the content.
      foreach ($headingNodes as $headingNode) {
        $headingNode->parentNode->removeChild($headingNode);
      }

      $output[] = new SisaltoSection($heading, self::getInnerHtml($node));
    }

    return $output;
  }

  /**
   * Get modification info (Muokkaustieto).
   */
  public function getModificationInfo(): ?string {
    $node = $this->xpath->query("//*[contains(@class, 'Muokkaustieto')]")->item(0);
    return $node?->nodeValue;
  }

  /**
   * Get appeal info (Muutoksenhakuohjeet).
   *
   * Format:
   *
   * ```
   * <section class="MuutoksenhakuohjeetSektio">
   *   <h3 class="MuutoksenhakuohjeetOtsikko">MUUTOKSENHAKUOHJEET</h3>
   *   <h4>VALITUSOSOITUS</h4>
   *   <p>Tähän päätökseen haetaan muutosta kunnallisvalituksella.</p>
   *   ...arbitrary HTML content...
   * </section>
   * ```
   *
   * Legacy format is missing the section wrapper. We detect the title
   * and get everything until the next section.
   *
   * ```
   * <h3 class="MuutoksenhakuOtsikko">Muutoksenhaku</h3>
   * <h4>VALITUSOSOITUS</h4>
   * <p>Tähän päätökseen haetaan muutosta kunnallisvalituksella.</p>
   * ...arbitrary HTML content...
   * <h3 class="*Otsikko">Next section title</h3>
   * ```
   */
  public function getAppealInfo(): ?string {
    // Try to find a section wrapper.
    foreach ($this->xpath->query("//*[contains(@class, 'MuutoksenhakuohjeetSektio')]") as $section) {
      // Remove section heading. We customize the heading in Drupal.
      foreach ($this->xpath->evaluate('//*[contains(@class, "MuutoksenhakuohjeetOtsikko")]', $section) as $el) {
        $el->parentNode->removeChild($el);
      }

      return self::getInnerHtml($section);
    }

    // Fall back to legacy format.
    $heading = $this->xpath->query("//*[contains(@class, 'MuutoksenhakuOtsikko')]");

    return self::getHtmlContentUntilBreakingElement($heading);
  }

  /**
   * Get presenter info (EsittelijaTiedot).
   *
   * Format:
   *
   * ```
   * <section class="EsittelijaTiedot">
   *   <h3 class="EsittelijaTiedot">Esittelijä</h3>
   *   <div></div>
   *   <div>Kaupunginhallitus</div>
   * </section>
   * ```
   *
   * Legacy format is missing the `EsittelijaTiedot` section wrapper.
   *
   * ```
   * <h3 class="EsittelijaTiedot">Esittelijä</h3>
   * <div>Pormestari</div>
   * <div>Aku Ankka</div>
   * ```
   */
  public function getPresenterInfo(): ?PresenterInfo {
    $sections = $this->xpath->query("//section[contains(@class, 'EsittelijaTiedot')]/*[not(self::h3)]");

    $content = '';
    if ($sections->length > 0) {
      foreach ($sections as $node) {
        $content .= $node->ownerDocument->saveHTML($node);
      }
    }
    else {
      // Legacy format:
      $content = self::getHtmlContentUntilBreakingElement(
        $this->xpath->query("//*[contains(@class, 'EsittelijaTiedot')]")
      );
    }

    if (!$content) {
      return NULL;
    }

    // Replace all HTML tags with #.
    $result = preg_replace('/<[^>]+>/', '#', $content);

    // Remove leading and trailing # or whitespace.
    $result = trim($result, "# \t\n\r\0\x0B");

    // Collapse multiple # into one and normalize spacing around them.
    $result = preg_replace('/#+/', '#', $result);
    $result = preg_replace('/\s*#\s*/', ' # ', $result);

    // Split into array.
    $parts = array_map('trim', explode('#', $result));

    $title = ucfirst($parts[0] ?? '') ?: NULL;
    $name = ucfirst($parts[1] ?? '') ?: NULL;

    return ($title || $name) ? new PresenterInfo($title, $name) : NULL;
  }

  /**
   * Get inner HTML of a DOM element.
   */
  private static function getInnerHtml(\DOMElement $node): string {
    $content = [];
    foreach ($node->childNodes as $child) {
      $content[] = $node->ownerDocument->saveHTML($child);
    }

    return implode('', $content);
  }

  /**
   * Get HTML content from first heading until next heading.
   *
   * @param \DOMNodeList $list
   *   Xpath query results.
   *
   * @return string|null
   *   HTML content as string, or NULL if content is empty.
   */
  private static function getHtmlContentUntilBreakingElement(\DOMNodeList $list): ?string {
    $output = NULL;
    if ($list->length < 1) {
      return NULL;
    }

    $current_item = $list->item(0);
    while ($current_item->nextSibling instanceof \DOMNode) {
      // Iterate over to next sibling. This skips the first one.
      $current_item = $current_item->nextSibling;

      if (!$current_item instanceof \DOMElement) {
        continue;
      }

      // H3 with a class is considered a breaking element.
      if ($current_item->nodeName === 'h3' && !empty($current_item->getAttribute('class'))) {
        break;
      }
      // More information section should stop before the signatures.
      if ($current_item->getAttribute('class') === 'SahkoinenAllekirjoitusSektio') {
        break;
      }

      // Strip empty nodes. Ahjo HTML seems to contain a lot of <p></p> tags.
      if (empty($current_item->nodeValue) && $current_item->nodeName !== 'img') {
        continue;
      }

      $output .= $current_item->ownerDocument->saveHTML($current_item);
    }

    return $output;
  }

}
