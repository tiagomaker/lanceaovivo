<?php

use App\Http\Controllers\Admin\GameController as AdminGameController;
use App\Http\Controllers\Admin\GameEventController;
use App\Http\Controllers\Admin\GameLineupController;
use App\Http\Controllers\Admin\GameLiveController;
use App\Http\Controllers\Admin\GameStatsController;
use App\Http\Controllers\Admin\HomeController as AdminHomeController;
use App\Http\Controllers\Admin\PlayerController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameShareImageController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('jogos/{game}', [GameController::class, 'show'])->name('games.show');
Route::get('jogos/{game}/imagem.png', GameShareImageController::class)
    ->middleware('throttle:60,1')
    ->name('games.image');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', AdminHomeController::class)->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::redirect('/', '/dashboard');

        Route::get('jogos', [AdminGameController::class, 'index'])->middleware('can:view_games')->name('games.index');

        Route::middleware('can:manage_games')->group(function () {
            Route::get('jogos/novo', [AdminGameController::class, 'create'])->name('games.create');
            Route::post('jogos', [AdminGameController::class, 'store'])->name('games.store');
            Route::get('jogos/{game}/editar', [AdminGameController::class, 'edit'])->name('games.edit');
            Route::put('jogos/{game}', [AdminGameController::class, 'update'])->name('games.update');
            Route::delete('jogos/{game}', [AdminGameController::class, 'destroy'])->name('games.destroy');
        });

        Route::middleware('can:narrate')->group(function () {
            Route::get('jogos/{game}/ao-vivo', [GameLiveController::class, 'show'])->name('games.live');
            Route::put('jogos/{game}/status', [GameLiveController::class, 'status'])->name('games.status');
            Route::put('jogos/{game}/escalacao', [GameLineupController::class, 'update'])->name('games.lineup');
            Route::put('jogos/{game}/estatisticas', [GameStatsController::class, 'update'])->name('games.stats');
            Route::put('jogos/{game}/estatisticas/exibir', [GameStatsController::class, 'visibility'])->name('games.statsVisibility');

            Route::post('jogos/{game}/lances', [GameEventController::class, 'store'])->name('games.events.store');
            Route::put('jogos/{game}/lances/{event}', [GameEventController::class, 'update'])->name('games.events.update');
            Route::delete('jogos/{game}/lances/{event}', [GameEventController::class, 'destroy'])->name('games.events.destroy');
        });

        Route::middleware('can:manage_teams')->group(function () {
            Route::get('times', [TeamController::class, 'index'])->name('teams.index');
            Route::get('times/novo', [TeamController::class, 'create'])->name('teams.create');
            Route::post('times', [TeamController::class, 'store'])->name('teams.store');
            Route::get('times/{team}', [TeamController::class, 'edit'])->name('teams.edit');
            Route::put('times/{team}', [TeamController::class, 'update'])->name('teams.update');
            Route::delete('times/{team}', [TeamController::class, 'destroy'])->name('teams.destroy');

            Route::post('times/{team}/jogadores', [PlayerController::class, 'store'])->name('players.store');
            Route::put('jogadores/{player}', [PlayerController::class, 'update'])->name('players.update');
            Route::delete('jogadores/{player}', [PlayerController::class, 'destroy'])->name('players.destroy');
        });

        Route::middleware('can:manage_users')->group(function () {
            Route::get('usuarios', [UserController::class, 'index'])->name('users.index');
            Route::get('usuarios/novo', [UserController::class, 'create'])->name('users.create');
            Route::post('usuarios', [UserController::class, 'store'])->name('users.store');
            Route::get('usuarios/{user}/editar', [UserController::class, 'edit'])->name('users.edit');
            Route::put('usuarios/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('usuarios/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        });
    });
});

require __DIR__.'/settings.php';
