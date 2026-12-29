<?php

namespace App\Jobs;

use App\Models\ComponentDoc;
use App\Models\TestCaseProposal;
use App\Services\Ai\AiProviderFactory;
use App\Services\SecretRedactor;
use App\Services\VectorSearchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateTestCasesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public ComponentDoc $componentDoc) {}

    public function handle(VectorSearchService $vectorSearch): void
    {
        $doc = $this->componentDoc->fresh(['component']);
        if (! $doc || ! $doc->component) {
            return;
        }

        $doc->update([
            'generation_status' => 'processing',
            'generation_error' => null,
        ]);

        try {
            $embedding = $vectorSearch->embed($doc->markdown_content);
            $vectorSearch->persistDocEmbedding($doc, $embedding);

            $affectedTestCases = $vectorSearch->findAffectedTestCases($doc->component, $embedding, 5);

            $provider = AiProviderFactory::make();
            $proposals = $provider->generateProposals($doc->component, $doc, $affectedTestCases);

            // Idempotent per doc revision: clear any stale unreviewed proposals for this exact doc revision
            TestCaseProposal::where('component_doc_id', $doc->id)
                ->where('status', 'pending_review')
                ->delete();

            foreach ($proposals as $proposal) {
                TestCaseProposal::create([
                    'component_id' => $doc->component_id,
                    'component_doc_id' => $doc->id,
                    'target_test_case_id' => $proposal['target_test_case_id'],
                    'ai_provider' => $provider->providerName(),
                    'ai_model' => $provider->modelName(),
                    'proposed_title' => $proposal['title'],
                    'proposed_steps' => $proposal['steps'],
                    'proposed_expected_result' => $proposal['expected_result'],
                    'proposed_script' => $proposal['playwright_script'],
                    'status' => 'pending_review',
                    'version' => 1,
                ]);
            }

            $doc->update([
                'generation_status' => 'completed',
                'generation_error' => null,
            ]);
        } catch (Throwable $e) {
            $doc->update([
                'generation_status' => 'failed',
                'generation_error' => SecretRedactor::redact($e->getMessage()),
            ]);

            throw $e;
        }
    }
}
