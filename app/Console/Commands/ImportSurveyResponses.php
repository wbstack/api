<?php

namespace App\Console\Commands;

use App\DTO\SurveyResponseRecord;
use App\Wiki;
use App\WikiManager;
use App\WikiQuestionnaireConsent;
use App\WikiQuestionnaireResponse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use League\Csv\Exception;
use League\Csv\Reader;
use League\Csv\Serializer\DenormalizationFailed;
use League\Csv\Serializer\Denormalizer;
use League\Csv\Serializer\TypeCastingFailed;
use League\Csv\UnavailableStream;

class ImportSurveyResponses extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'wbs-survey:import {file} {--delimiter=,} {--dry-run}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Imports the specified CSV file';

    /**
     * Execute the console command.
     */
    public function handle(): int {
        $file = trim($this->argument('file'));
        $delimiter = trim($this->option('delimiter'));
        $dryRun = $this->option('dry-run');

        try {
            $reader = Reader::fromPath($file)
                ->setDelimiter($delimiter)
                ->setHeaderOffset(0);
        } catch (UnavailableStream $e) {
            $this->error("File $file could not be opened.");
            return static::FAILURE;
        } catch (Exception $e) {
            $this->error("Reading the file failed: {$e->getMessage()}");
            return static::FAILURE;
        }

        $count = $reader->count();
        $successCount = 0;
        $skippedCount = 0;
        $failedCount = 0;

        $this->info("Read $count records from the file. Begin importing…");
        $this->newLine();

        $denormalizer = new Denormalizer(SurveyResponseRecord::class, $reader->getHeader());

        DB::beginTransaction();

        foreach ($reader->getRecords() as $offset => $row) {
            if (trim($row['Survey ID']) === '') {
                $this->warn("Skipping row $offset (ID: {$row['ID']}) with no survey response...");
                $skippedCount++;
                continue;
            }

            try {
                /** @var SurveyResponseRecord $record */
                $record = $denormalizer->denormalize($row);

                $wiki = Wiki::find($record->wikiId);

                if ($wiki === null) {
                    $this->warn("Wiki {$record->wikiId} ({$record->domain}) does not exist, skipping...");
                    $skippedCount++;
                    continue;
                }

                if ($wiki->wikiQuestionnaireResponses()->exists()) {
                    $this->warn("Wiki {$record->wikiId} ({$record->domain}) already has a response, skipping...");
                    $skippedCount++;
                    continue;
                }

                $this->createResponse($record);
                $this->createConsent($record);

                $successCount++;
            } catch (TypeCastingFailed|DenormalizationFailed $e) {
                $this->output->warning(["Could not parse survey row (ID: {$row['ID']}, Survey ID: {$row['Survey ID']}):", $e->getMessage()]);
                $failedCount++;
                continue;
            } catch (\Throwable $e) {
                $this->output->warning(["An error occurred (ID: {$row['ID']}, Survey ID: {$row['Survey ID']}):", $e->getMessage()]);
                $failedCount++;
                continue;
            }
        }

        $this->output->table(
            ['Result', 'Affected rows'],
            [
                ['Imported', $successCount],
                ['Skipped', $skippedCount],
                ['Failed', $failedCount],
            ]
        );

        if ($failedCount > 0) {
            DB::rollBack();
            $this->output->error("Some responses were not imported successfully. See the output above for more details. Nothing has been written to the DB.");
            return static::FAILURE;
        }

        if ($dryRun) {
            DB::rollBack();
        } else {
            DB::commit();
        }

        $this->output->success("Successfully imported $successCount responses.");
        return static::SUCCESS;
    }

    /**
     * @throws \Throwable
     */
    private function createResponse(SurveyResponseRecord $record): void {
        $response = WikiQuestionnaireResponse::create([
            'wiki_id' => $record->wikiId,
            'reuse_intention' => $record->getReuseIntention(),
            'purpose' => $record->purpose,
            'dataset_description' => $record->datasetDescription,
            'audience' => $record->audience,
            'contributors' => $record->contributors,
            'knowledge_equity' => $record->knowledgeEquity,
        ]);

        $response->forceFill(['created_at' => $record->submitted]);
        $response->save();
    }

    private function createConsent(SurveyResponseRecord $record): void {
        $manager = WikiManager::whereWikiId($record->wikiId)->first();

        if ($manager === null) {
            throw new \Exception("No manager found for Wiki {$record->wikiId}, consent could not be stored.");
        }

        $consent = WikiQuestionnaireConsent::whereWikiId($record->wikiId)->first();

        if ($consent) {
            $this->info("Consent record for wiki {$record->wikiId} already exists ({$consent->id})");
            return;
        }

        WikiQuestionnaireConsent::create([
            'wiki_id' => $record->wikiId,
            'user_id' => $manager->user_id,
            'consented_at' => $record->submitted,
        ]);
    }
}
