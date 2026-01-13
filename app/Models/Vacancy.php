<?php

namespace App\Models;

use App\Traits\HasEmbeddings;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Searchable;

class Vacancy extends Model
{
    use Searchable, HasFactory, HasEmbeddings;

    protected $table = 'vacancies';

    protected $fillable = [
        'title',
        'description',
        'embedding'
    ];

    protected function casts(): array
    {
        return [
            'title' => 'string',
            'description' => 'string',
            // Don't cast embedding as array - it's stored as PostgreSQL vector type
        ];
    }

    /**
     * Get the indexable data array for the model.
     *
     * @return array<string, mixed>
     */
    public function toSearchableArray(): array
    {
        return [
            'content' => "{$this->title}\n\n{$this->description}",
        ];
    }

    /**
     * Get the embedding as an array.
     *
     * @return array|null
     */
    public function getEmbeddingArrayAttribute(): ?array
    {
        if (empty($this->embedding)) {
            return null;
        }

        // Parse PostgreSQL vector string format: [1,2,3,...]
        $embedding = trim($this->embedding, '[]');
        return array_map('floatval', explode(',', $embedding));
    }

    /**
     * Get the value used to index the model.
     *
     * @return mixed
     */
    public function getScoutKey(): mixed
    {
        return $this->getKey();
    }

    /**
     * Get the key name used to index the model.
     *
     * @return mixed
     */
    public function getScoutKeyName(): mixed
    {
        return $this->getKeyName();
    }

}
