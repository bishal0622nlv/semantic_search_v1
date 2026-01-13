<?php

namespace App\Services;

use App\Models\Vacancy;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SemanticSearchService
{
    /**
     * Perform semantic search on vacancies.
     *
     * @param string $queryString
     * @return Collection<Vacancy>
     */
    public function search(string $queryString): Collection
    {
        // Step 1: Convert query_string -> Vector (via OpenAI)
        $queryEmbedding = $this->generateQueryEmbedding($queryString);

        if ($queryEmbedding === null) {
            Log::error('Failed to generate query embedding');
            return collect([]);
        }

        // Step 2: Vector Similarity Search (via pgvector)
        return $this->performVectorSimilaritySearch($queryEmbedding);
    }

    /**
     * Generate embedding for the search query.
     *
     * @param string $queryString
     * @return array|null
     */
    protected function generateQueryEmbedding(string $queryString): ?array
    {
        try {
            $command = 'python3 ' . public_path('scripts/embedded_vector.py') . ' ' . escapeshellarg($queryString);

            $descriptorspec = [
                0 => ['pipe', 'r'],  // stdin
                1 => ['pipe', 'w'],  // stdout
                2 => ['pipe', 'w'],  // stderr
            ];

            $process = proc_open($command, $descriptorspec, $pipes);

            if (!is_resource($process)) {
                Log::error('Failed to start Python script process');
                return null;
            }

            // Close stdin as we don't need it
            fclose($pipes[0]);

            // Read stdout and stderr
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);

            // Close pipes
            fclose($pipes[1]);
            fclose($pipes[2]);

            // Wait for the process to complete and get the exit code
            $exitCode = proc_close($process);

            if ($exitCode !== 0) {
                Log::error('Python script exited with error', [
                    'exit_code' => $exitCode,
                    'stderr' => $stderr,
                    'stdout' => $stdout,
                ]);
                return null;
            }

            // Check if response is valid array
            $embedding = json_decode($stdout, true);
            if (is_array($embedding)) {
                return $embedding;
            } else {
                Log::error('Invalid embedding response from Python script', [
                    'response' => $stdout,
                    'stderr' => $stderr,
                ]);
                return null;
            }


            /* If in future use OPEN API EMBEDDING MODEL
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . config('services.openai.api_key'),
                'Content-Type' => 'application/json',
            ])->post('https://api.openai.com/v1/embeddings', [
                'model' => 'text-embedding-3-small',
                'input' => $queryString,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['data'][0]['embedding'] ?? null;
            }

            Log::error('OpenAI API error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return null;*/
        } catch (\Exception $e) {
            Log::error('Failed to generate query embedding', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Perform vector similarity search using pgvector.
     *
     * @param array $queryEmbedding
     * @return Collection<Vacancy>
     */
    protected function performVectorSimilaritySearch(array $queryEmbedding): Collection
    {
        // Convert embedding array to PostgreSQL vector format
        $vectorString = '[' . implode(',', $queryEmbedding) . ']';

        // Use pgvector's cosine distance operator (<->) for similarity search
        // Results are ordered by similarity (1 - cosine_distance = cosine_similarity)
        $results = Vacancy::query()
            ->selectRaw('*, 1 - (embedding <=> ?::vector) as similarity', [$vectorString])
            ->whereNotNull('embedding')
            ->orderByRaw('embedding <=> ?::vector', [$vectorString])
            ->get();

        return $results;
    }
}
