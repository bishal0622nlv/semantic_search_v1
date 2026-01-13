<?php

namespace App\Traits;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

trait HasEmbeddings
{
    /**
     * Temporary storage for pending embeddings (keyed by model class and ID).
     *
     * @var array<string, array>
     */
    protected static array $pendingEmbeddings = [];

    /**
     * Generate embedding for the model using OpenAI API.
     *
     * @return array|null
     */
    public function generateEmbedding(): ?array
    {
        $text = $this->getEmbeddingText();

        if (empty($text)) {
            return null;
        }

        try {
            $command = 'python3 ' . public_path('scripts/embedded_vector.py') . ' ' . escapeshellarg($text);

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

//            $response = Http::withHeaders([
//                'Authorization' => 'Bearer ' . config('services.openai.api_key'),
//                'Content-Type' => 'application/json',
//            ])->post('https://api.openai.com/v1/embeddings', [
//                'model' => 'text-embedding-3-small',
//                'input' => $text,
//            ]);
//
//            if ($response->successful()) {
//                $data = $response->json();
//                return $data['data'][0]['embedding'] ?? null;
//            }
//
//            Log::error('OpenAI API error', [
//                'status' => $response->status(),
//                'body' => $response->body(),
//            ]);

        } catch (\Exception $e) {
            Log::error('Failed to generate embedding', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Get the text to generate embedding from.
     *
     * @return string
     */
    protected function getEmbeddingText(): string
    {
        $searchableArray = method_exists($this, 'toSearchableArray')
            ? $this->toSearchableArray()
            : [];

        return implode(' ', array_values($searchableArray));
    }

    /**
     * Format embedding array as PostgreSQL vector string.
     *
     * @param array $embedding
     * @return string
     */
    protected function formatEmbeddingAsVector(array $embedding): string
    {
        return '[' . implode(',', $embedding) . ']';
    }

    /**
     * Boot the trait and set up model events.
     *
     * @return void
     */
    public static function bootHasEmbeddings(): void
    {
        static::saving(function ($model) {
            // Store embedding data temporarily to use after save
            if ($model->isDirty(['title', 'description']) && $model->exists === false) {
                $embedding = $model->generateEmbedding();
                if ($embedding !== null) {
                    // Store in static array, keyed by object ID (won't be persisted)
                    $objectId = spl_object_id($model);
                    static::$pendingEmbeddings[$objectId] = $embedding;
                    // Don't set embedding here, we'll update it after save
                    $model->setAttribute('embedding', null);
                }
            }
        });

        static::updating(function ($model) {
            // Store embedding data temporarily to use after save
            if ($model->isDirty(['title', 'description'])) {
                $embedding = $model->generateEmbedding();
                if ($embedding !== null) {
                    // Store in static array, keyed by object ID (won't be persisted)
                    $objectId = spl_object_id($model);
                    static::$pendingEmbeddings[$objectId] = $embedding;
                    // Don't set embedding here, we'll update it after save
                    $model->setAttribute('embedding', null);
                }
            }
        });

        static::saved(function ($model) {
            // Update embedding using raw SQL after the model is saved
            $objectId = spl_object_id($model);
            if (isset(static::$pendingEmbeddings[$objectId])) {
                $embedding = static::$pendingEmbeddings[$objectId];
                $vectorString = $model->formatEmbeddingAsVector($embedding);

                // Get the primary key value - ensure it exists
                $keyName = $model->getKeyName();
                $keyValue = $model->getKey();

                if ($keyValue === null) {
                    Log::error('Cannot update embedding: model has no primary key value', [
                        'model' => get_class($model),
                        'key_name' => $keyName,
                    ]);
                    unset(static::$pendingEmbeddings[$objectId]);
                    return;
                }

                // Escape the vector string for SQL (escape single quotes)
                $escapedVector = str_replace("'", "''", $vectorString);

                // Use query builder with DB::raw() to properly cast the vector
                DB::table($model->getTable())
                    ->where($keyName, $keyValue)
                    ->update([
                        'embedding' => DB::raw("'{$escapedVector}'::vector"),
                    ]);

                // Refresh the model to get the updated embedding
                $model->refresh();

                // Clear the temporary data
                unset(static::$pendingEmbeddings[$objectId]);
            }
        });
    }
}
