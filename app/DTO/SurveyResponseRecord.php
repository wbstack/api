<?php
namespace App\DTO;

use App\Enums\ReuseIntention;
use DateTimeImmutable;
use League\Csv\Serializer\MapCell;
use League\Csv\Serializer\MapRecord;

#[MapRecord(convertEmptyStringToNull: true, trimFieldValueBeforeCasting: true)]
final readonly class SurveyResponseRecord
{
    #[MapCell(column: 'Submitted')]
    public DateTimeImmutable $submitted;

    #[MapCell(column: 'Wiki ID')]
    public int $wikiId;

    #[MapCell(column: 'Domain')]
    public string $domain;

    #[MapCell(column: 'Intended purpose')]
    public ?string $purpose;

    #[MapCell(column: 'Dataset')]
    public ?string $datasetDescription;

    #[MapCell(column: 'Audience')]
    public ?string $audience;

    #[MapCell(column: 'Contributors')]
    public ?string $contributors;

    #[MapCell(column: 'Knowledge equity')]
    public ?string $knowledgeEquity;

    private ?ReuseIntention $reuseIntention;

    #[MapCell(column: 'Intended for reuse?')]
    public function setReuseIntention(mixed $reuseIntention): void {
        $this->reuseIntention = match ($reuseIntention) {
            'Intended for reuse' => ReuseIntention::INTENDED,
            'Not intended for reuse' => ReuseIntention::NOT_INTENDED,
            'Not ready for reuse' => ReuseIntention::NOT_READY,
            default => null,
        };
    }

    public function getReuseIntention(): ?ReuseIntention {
        return $this->reuseIntention;
    }
}
