<?php

declare(strict_types=1);

namespace Drupal\paatokset_ahjo_api\AhjoProxy\DTO;

use Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyException;

/**
 * Ahjo meeting agenda item DTO.
 */
final readonly class AhjoAgendaItem {

  /**
   * Constructs a new instance.
   *
   * @param string $title
   *   Agenda item title.
   * @param string|null $agendaPoint
   *   Agenda point.
   * @param string|null $caseIdLabel
   *   Case ID label (e.g., HEL 2025-007790).
   * @param string $html
   *   Agenda item content. Empty if the content is not available.
   * @param \stdClass $pdf
   *   Agenda item document.
   * @param \stdClass[] $attachments
   *   Attachment documents.
   * @param string|null $decisionHistoryHtml
   *   Decision history content.
   * @param \stdClass|null $decisionHistoryPdf
   *   Decision history document.
   */
  public function __construct(
    public string $title,
    public ?string $agendaPoint,
    public ?string $caseIdLabel,
    public string $html,
    public \stdClass $pdf,
    public array $attachments,
    public ?string $decisionHistoryHtml,
    public ?\stdClass $decisionHistoryPdf,
  ) {}

  /**
   * Construct self from deserialized Ahjo response.
   *
   * @throws \Drupal\paatokset_ahjo_api\AhjoProxy\AhjoProxyException
   */
  public static function fromAhjoObject(\stdClass $object): self {
    $pdf = $object->PDF ?? NULL;

    if (empty($object->AgendaItem) || !$pdf instanceof \stdClass || empty($pdf->NativeId)) {
      throw new AhjoProxyException('Agenda item data not found in response.');
    }

    // Ahjo returns an object with empty properties if there is no history.
    $historyPdf = $object->DecisionHistoryPDF ?? NULL;

    return new self(
      $object->AgendaItem,
      isset($object->AgendaPoint) ? (string) $object->AgendaPoint : NULL,
      $object->CaseIDLabel ?? NULL,
      $object->HTML ?? '',
      $pdf,
      $object->Attachments ?? [],
      $object->DecisionHistoryHTML ?? NULL,
      $historyPdf instanceof \stdClass && !empty($historyPdf->NativeId) ? $historyPdf : NULL,
    );
  }

}
