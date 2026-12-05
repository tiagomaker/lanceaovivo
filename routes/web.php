<?php

use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AutoImportController;
use App\Http\Controllers\Admin\ChannelController as AdminChannelController;
use App\Http\Controllers\Admin\GameController as AdminGameController;
use App\Http\Controllers\Admin\GameEventController;
use App\Http\Controllers\Admin\GameFeedController;
use App\Http\Controllers\Admin\GameImportController;
use App\Http\Controllers\Admin\GameLineupController;
use App\Http\Controllers\Admin\GameLiveController;
use App\Http\Controllers\Admin\GameStatsController;
use App\Http\Controllers\Admin\HomeController as AdminHomeController;
use App\Http\Controllers\Admin\PlayerController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\FanController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\GameShareImageController;
use App\Http\Controllers\GrenalController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Hosted\ChannelController;
use App\Http\Controllers\Hosted\LandingController;
use App\Http\Controllers\Hosted\RegisterController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Middleware\EnsureChannelAccess;
use App\Models\Channel;
use App\Support\Hosted;
use Illuminate\Support\Facades\Route;

// The hosted domain (meu.lanceaovivo.com.br): channels people sign up for.
// Its panel, login and settings are the same routes as the main site's; the
// account decides which channel they work on.
Route::domain(Hosted::domain())->group(function () {
    Route::get('/', LandingController::class)->name('hosted.home');

    Route::middleware('guest')->group(function () {
        Route::get('cadastro', [RegisterController::class, 'create'])->name('hosted.register');
        Route::post('cadastro', [RegisterController::class, 'store'])->middleware('throttle:10,10')->name('hosted.register.store');
    });
});

Route::get('/', HomeController::class)->name('home');
Route::get('grenal', GrenalController::class)->name('grenal');
Route::get('noticias', NewsController::class)->name('news');
Route::post('contato', ContactController::class)->middleware('throttle:5,10')->name('contact');
// Old address of the match page; links shared before the readable URLs keep working.
Route::get('jogos/{game}', [GameController::class, 'legacy'])->name('games.legacy');
Route::get('jogos/{game}/imagem.png', GameShareImageController::class)
    ->middleware('throttle:60,1')
    ->name('games.image');

// Fans on the public match page: polls, reactions and goal alerts.
Route::middleware('throttle:60,1')->prefix('jogos/{game}')->name('games.')->group(function () {
    Route::post('palpite', [FanController::class, 'winner'])->name('vote.winner');
    Route::post('craque', [FanController::class, 'mvp'])->name('vote.mvp');
    Route::post('lances/{event}/reacao', [FanController::class, 'react'])->name('react');
    Route::post('avisos', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('avisos', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
});

Route::middleware(['auth', 'verified', EnsureChannelAccess::class])->group(function () {
    Route::get('dashboard', AdminHomeController::class)->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::redirect('/', '/dashboard');

        Route::get('jogos', [AdminGameController::class, 'index'])->middleware('can:view_games')->name('games.index');

        Route::middleware('can:manage_games')->group(function () {
            Route::get('jogos/novo', [AdminGameController::class, 'create'])->name('games.create');
            Route::get('jogos/buscar', [GameImportController::class, 'index'])->name('games.import');
            Route::post('jogos/buscar', [GameImportController::class, 'store'])->middleware('throttle:20,1')->name('games.import.store');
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
            Route::put('jogos/{game}/torcida', [GameStatsController::class, 'interactions'])->name('games.interactions');

            Route::post('jogos/{game}/fonte', [GameFeedController::class, 'store'])->middleware('throttle:20,1')->name('games.feed.store');
            Route::put('jogos/{game}/fonte', [GameFeedController::class, 'update'])->name('games.feed.update');
            Route::post('jogos/{game}/fonte/sincronizar', [GameFeedController::class, 'sync'])->middleware('throttle:30,1')->name('games.feed.sync');
            Route::delete('jogos/{game}/fonte', [GameFeedController::class, 'destroy'])->name('games.feed.destroy');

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

        Route::middleware('can:manage_channels')->group(function () {
            Route::get('analytics', AnalyticsController::class)->name('analytics');
            Route::get('importacao-automatica', [AutoImportController::class, 'index'])->name('auto-import.index');
            Route::put('importacao-automatica', [AutoImportController::class, 'update'])->name('auto-import.update');
            Route::post('importacao-automatica/buscar', [AutoImportController::class, 'run'])->name('auto-import.run');
            Route::get('canais', [AdminChannelController::class, 'index'])->name('channels.index');
            Route::get('canais/{channel}', [AdminChannelController::class, 'show'])->name('channels.show');
            Route::put('canais/{channel}/suspender', [AdminChannelController::class, 'suspend'])->name('channels.suspend');
            Route::put('canais/{channel}/reativar', [AdminChannelController::class, 'restore'])->name('channels.restore');
            Route::delete('canais/{channel}', [AdminChannelController::class, 'destroy'])->name('channels.destroy');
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

// A channel's pages: meu.lanceaovivo.com.br/canal and /canal/5/gremio-x-mirassol.
// Near the end, so the panel and login paths above win on that domain too.
Route::domain(Hosted::domain())->group(function () {
    Route::get('{channel:slug}', ChannelController::class)
        ->where('channel', Channel::routePattern())
        ->name('channels.show');
    Route::get('{channel:slug}/{game}/{slug?}', [GameController::class, 'showInChannel'])
        ->where('channel', Channel::routePattern())
        ->whereNumber('game')
        ->where('slug', '[a-z0-9-]+')
        ->name('channels.games.show');
});

// Public match page: /5/gremio-x-mirassol-campeonato-brasileiro. Last, so it never shadows other routes.
Route::get('{game}/{slug?}', [GameController::class, 'show'])
    ->whereNumber('game')
    ->where('slug', '[a-z0-9-]+')
    ->name('games.show');
