<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Staudenmeir\EloquentEagerLimit\HasEagerLimit;

class Game extends Model
{
    use HasFactory, HasEagerLimit;

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'games';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'provider_id',
        'game_id',
        'game_name',
        'game_code',
        'game_type',
        'cover',
        'status',
        'views',
        'is_featured',
        'show_home',
        'original'
    ];

    /**
     * Jogos que o jogador pode ver e abrir: ativos e de um tipo (clone ou oficial) ligado no painel
     */
    public function scopeAvailable(Builder $query): void
    {
        $keys = GamesKey::first();

        $query->where('games.status', 1)
            ->when($keys && !$keys->clones_enabled, fn (Builder $query) => $query->where('games.original', 1))
            ->when($keys && !$keys->originals_enabled, fn (Builder $query) => $query->where('games.original', 0));
    }

    /**
     * Traz favoritos e curtidas na mesma consulta. Sem isso, cada jogo da lista faz até 4 consultas.
     */
    public function scopeWithStats(Builder $query): void
    {
        $query->withCount(['favorites', 'likes']);

        if (auth('api')->check()) {
            $mine = fn (Builder $query) => $query->where('user_id', auth('api')->id());
            $query->withExists(['favorites as my_favorite' => $mine, 'likes as my_like' => $mine]);
        }
    }

    protected $hidden = ['favorites_count', 'likes_count', 'my_favorite', 'my_like'];

    protected $appends = ['hasFavorite', 'totalFavorites', 'hasLike', 'totalLikes', 'dateHumanReadable', 'createdAt' ];

    /**
     * Total Favorites
     * @return int
     */
    public function getTotalFavoritesAttribute()
    {
        return (int) ($this->attributes['favorites_count'] ?? $this->favorites()->count());
    }

    /**
     * Total Favorites
     * @return int
     */
    public function getTotalLikesAttribute()
    {
        return (int) ($this->attributes['likes_count'] ?? $this->likes()->count());
    }

    /**
     * Has Favorite
     * @return int
     */
    public function getHasLikeAttribute()
    {
        if (isset($this->attributes['my_like'])) {
            return (bool) $this->attributes['my_like'];
        }

        if(auth('api')->check() && !empty($this->attributes['id'])) {
            $like = GameLike::whereUserId(auth('api')->id())->where('game_id', $this->attributes['id'])->first();
            if(!empty($like)) {
                return true;
            }
            return false;
        }
        return false;
    }

    /**
     * Has Favorite
     * @return int
     */
    public function getHasFavoriteAttribute()
    {
        if (isset($this->attributes['my_favorite'])) {
            return (bool) $this->attributes['my_favorite'];
        }

       if(auth('api')->check() && !empty($this->attributes['id'])) {
           $favorite = GameFavorite::whereUserId(auth('api')->id())->where('game_id', $this->attributes['id'])->first();
           if(!empty($favorite)) {
               return true;
           }
           return false;
       }
       return false;
    }

    /**
     * @return BelongsTo
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id', 'id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function categories(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function favorites(): HasMany
    {
        return $this->hasMany(GameFavorite::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function likes(): HasMany
    {
        return $this->hasMany(GameLike::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(GameReview::class);
    }


    /**
     * @return mixed
     */
    public function getCreatedAtAttribute()
    {
        return Carbon::parse($this->attributes['created_at'])->format('Y-m-d');
    }

    /**
     * @return mixed
     */
    public function getDateHumanReadableAttribute()
    {
        return Carbon::parse($this->created_at)->diffForHumans();
    }
}
