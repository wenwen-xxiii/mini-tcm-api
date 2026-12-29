<?php

namespace App\Services;

use App\Models\Component;
use App\Models\ComponentDoc;
use App\Models\TestCase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class VectorSearchService
{
    public const DIMENSIONS = 768;

    /**
     * Compute a normalized embedding vector (via Gemini embedding API if configured,
     * or deterministic hash-projection embedding for offline/local testing).
     *
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $apiKey = (string) config('services.gemini.api_key', '');
        if ($apiKey !== '') {
            try {
                $response = Http::timeout(20)
                    ->acceptJson()
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent?key={$apiKey}",
                        [
                            'content' => [
                                'parts' => [['text' => mb_substr($text, 0, 8000)]],
                            ],
                        ]
                    );

                if ($response->successful()) {
                    $values = data_get($response->json(), 'embedding.values');
                    if (is_array($values) && count($values) > 0) {
                        return array_map('floatval', $values);
                    }
                }
            } catch (Throwable) {
                // Fall back to local deterministic embedding
            }
        }

        return $this->localDeterministicEmbedding($text, 64);
    }

    /**
     * Persist embedding to both embedding_json and native pgvector column when available.
     *
     * @param  array<int, float>  $vector
     */
    public function persistDocEmbedding(ComponentDoc $doc, array $vector): void
    {
        $doc->update(['embedding_json' => $vector]);
        $this->syncPgVectorColumn('component_docs', $doc->id, $vector);
    }

    /**
     * @param  array<int, float>  $vector
     */
    public function persistTestCaseEmbedding(TestCase $testCase, array $vector): void
    {
        $testCase->update(['embedding_json' => $vector]);
        $this->syncPgVectorColumn('test_cases', $testCase->id, $vector);
    }

    /**
     * Find approved test cases most similar to the updated component doc.
     *
     * @param  array<int, float>  $queryVector
     * @return Collection<int, TestCase>
     */
    public function findAffectedTestCases(Component $component, array $queryVector, int $limit = 5): Collection
    {
        if (DB::connection()->getDriverName() === 'pgsql' && count($queryVector) === self::DIMENSIONS) {
            try {
                $vectorLiteral = '['.implode(',', array_map(fn (float $v) => sprintf('%.6f', $v), $queryVector)).']';
                $ids = DB::select(
                    "SELECT id FROM test_cases WHERE component_id = ? AND status = 'approved' AND embedding IS NOT NULL ORDER BY embedding <=> ?::vector LIMIT ?",
                    [$component->id, $vectorLiteral, $limit]
                );

                if (count($ids) > 0) {
                    $idList = array_map(fn ($row) => (int) $row->id, $ids);

                    return TestCase::whereIn('id', $idList)->get();
                }
            } catch (Throwable) {
                // Fall through to PHP cosine similarity
            }
        }

        $candidates = $component->testCases()
            ->where('status', 'approved')
            ->get();

        return $candidates
            ->map(function (TestCase $tc) use ($queryVector) {
                $vec = is_array($tc->embedding_json) && count($tc->embedding_json) === count($queryVector)
                    ? $tc->embedding_json
                    : $this->localDeterministicEmbedding(
                        $tc->title.' '.implode(' ', $tc->steps).' '.$tc->expected_result,
                        count($queryVector)
                    );

                return [
                    'test_case' => $tc,
                    'score' => $this->cosineSimilarity($queryVector, $vec),
                ];
            })
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('test_case')
            ->values();
    }

    /**
     * @param  array<int, float>  $vector
     */
    private function syncPgVectorColumn(string $table, int $id, array $vector): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql' || count($vector) !== self::DIMENSIONS) {
            return;
        }

        try {
            $literal = '['.implode(',', array_map(fn (float $v) => sprintf('%.6f', $v), $vector)).']';
            DB::statement("UPDATE {$table} SET embedding = ?::vector WHERE id = ?", [$literal, $id]);
        } catch (Throwable) {
            // pgvector column not present; embedding_json remains source of truth
        }
    }

    /**
     * @return array<int, float>
     */
    private function localDeterministicEmbedding(string $text, int $dims): array
    {
        $vector = array_fill(0, $dims, 0.0);
        $tokens = preg_split('/[^a-z0-9]+/i', strtolower($text)) ?: [];

        foreach ($tokens as $token) {
            if ($token === '') {
                continue;
            }
            $hash = crc32($token);
            $idx = abs($hash) % $dims;
            $vector[$idx] += 1.0;
        }

        $norm = sqrt(array_sum(array_map(fn (float $v) => $v * $v, $vector)));
        if ($norm > 0.0) {
            $vector = array_map(fn (float $v) => round($v / $norm, 6), $vector);
        }

        return $vector;
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    private function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $len = min(count($a), count($b));

        for ($i = 0; $i < $len; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }
}
