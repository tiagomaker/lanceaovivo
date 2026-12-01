<?php

namespace Database\Seeders;

use App\Enums\EventType;
use App\Enums\GameStatus;
use App\Enums\Position;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Models\User;
use App\Support\LineupBuilder;
use Carbon\CarbonInterface;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Fictional clubs from a fictional regional cup. Squad lists are
     * [number => name] grouped by position.
     */
    private const CLUBS = [
        'serrano' => [
            'team' => ['name' => 'Serrano FC', 'short_name' => 'SER', 'city' => 'Bento Gonçalves', 'coach' => 'Ademir Pasqualotto', 'primary_color' => '#166534', 'secondary_color' => '#f4efe1', 'crest_shape' => 'classic'],
            'venue' => 'Estádio da Montanha',
            'squad' => [
                'GK' => [1 => 'Renan Tasca', 12 => 'Júlio Bortolini'],
                'DF' => [2 => 'Matheus Zanella', 3 => 'Caio Rigon', 4 => 'Diego Fontana', 6 => 'Lucas Brandalise', 13 => 'Éverton Pagliarin', 14 => 'Nicolas Basso', 22 => 'Wellington Serafini'],
                'MF' => [5 => 'Gustavo Marcon', 8 => "Pedro Dall'Agnol", 10 => 'Thiago Valduga', 15 => 'Rafael Tomasi', 16 => 'Bruno Cavagnolli', 17 => 'Henrique Zatti', 18 => 'Felipe Caon', 20 => 'Murilo Lazzari'],
                'FW' => [7 => 'Kauã Spiandorello', 9 => 'Jonas Ferrari', 11 => 'Vitinho Bergamo', 19 => 'Alan Perini', 21 => 'Davi Sartori'],
            ],
        ],
        'vinhedo' => [
            'team' => ['name' => 'Real Vinhedo', 'short_name' => 'RVI', 'city' => 'Garibaldi', 'coach' => 'Roberto Casagrande', 'primary_color' => '#7a1f3d', 'secondary_color' => '#e9c46a', 'crest_shape' => 'iberian'],
            'venue' => 'Arena das Parreiras',
            'squad' => [
                'GK' => [1 => 'Marcelo Pizzato', 23 => 'Arthur Grando'],
                'DF' => [2 => 'Ícaro Menegotto', 3 => 'Leandro Dal Pizzol', 4 => 'Fábio Scopel', 6 => 'Samuel Rossato', 13 => 'Gabriel Ferronato', 14 => 'Otávio Benini', 15 => 'João Vitor Faccin'],
                'MF' => [5 => 'Elias Tonet', 8 => 'André Possamai', 10 => 'Leo Carraro', 16 => 'Mateus Gasperin', 17 => 'Igor Zanotto', 18 => 'Ramon Bettiol', 20 => 'Yuri Pedrotti', 21 => 'Douglas Cainelli'],
                'FW' => [7 => 'Breno Tessari', 9 => 'Fernando Vanin', 11 => 'Patrick Debiasi', 19 => 'Wesley Morandi', 22 => 'Cauê Bonatto'],
            ],
        ],
        'pampa' => [
            'team' => ['name' => 'Atlético Pampa', 'short_name' => 'ATP', 'city' => 'Santa Maria', 'coach' => 'Sérgio Lemes', 'primary_color' => '#1e3a5f', 'secondary_color' => '#f1faee', 'crest_shape' => 'crown'],
            'venue' => 'Estádio Coxilha',
            'squad' => [
                'GK' => [1 => 'Rodrigo Saldanha', 12 => 'Emerson Pacheco'],
                'DF' => [2 => 'Gilberto Fagundes', 3 => 'Tiago Dornelles', 4 => 'Anderson Lucena', 6 => 'Vinícius Bastos', 13 => 'Lauro Quintana', 14 => 'Cristian Ávila', 15 => 'Juliano Peixoto'],
                'MF' => [5 => 'Márcio Chaves', 8 => 'Leonardo Furtado', 10 => 'Paulo Vargas', 16 => 'Maicon Rosa', 17 => 'Sandro Godoy', 18 => 'Ezequiel Moraes', 20 => 'Fabrício Silveira', 21 => 'Jean Lopes'],
                'FW' => [7 => 'Nathan Cabral', 9 => 'Rogério Pires', 11 => 'Danilo Farias', 19 => 'Hugo Medeiros', 22 => 'Kevin Nunes'],
            ],
        ],
        'litoral' => [
            'team' => ['name' => 'União Litoral', 'short_name' => 'UNL', 'city' => 'Torres', 'coach' => 'Marcos Guedes', 'primary_color' => '#c2410c', 'secondary_color' => '#fff7ed', 'crest_shape' => 'hexagon'],
            'venue' => 'Estádio Beira-Mar',
            'squad' => [
                'GK' => [1 => 'Alex Teixeira', 12 => 'Wagner Prates'],
                'DF' => [2 => 'Ramires Boeira', 3 => 'Vitor Hugo Selau', 4 => 'Ronaldo Mello', 6 => 'Edson Klein', 13 => 'Jefferson Machado', 14 => 'Heitor Raupp', 15 => 'Natã Schmitt'],
                'MF' => [5 => 'Luan Bitencourt', 8 => 'Ricardo Hoff', 10 => 'Mauro Kuhn', 16 => 'Pablo Webber', 17 => 'Daniel Stoll', 18 => 'Josué Fraga', 20 => 'Robson Silva', 21 => 'Adriel Ramos'],
                'FW' => [7 => 'Ítalo Mendes', 9 => 'Juninho Brum', 11 => 'Sidnei Rocha', 19 => 'Tales Vieira', 22 => 'Enzo Martins'],
            ],
        ],
    ];

    /** @var array<string, Team> */
    private array $teams = [];

    public function run(): void
    {
        // No factory here: the production image ships without Faker.
        User::forceCreate([
            'name' => 'Narrador',
            'email' => 'admin@lanceaovivo.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'is_master' => true,
            'permissions' => array_keys(User::PERMISSIONS),
        ]);

        foreach (self::CLUBS as $key => $club) {
            $team = Team::create($club['team']);
            foreach ($club['squad'] as $position => $players) {
                foreach ($players as $number => $name) {
                    $team->players()->create(['name' => $name, 'number' => $number, 'position' => Position::from($position)]);
                }
            }
            $this->teams[$key] = $team;
        }

        $this->liveGame();
        $this->finishedGame();
        $this->upcomingGames();
    }

    /** Serrano x Real Vinhedo, 67 minutes in, so the public page has something happening. */
    private function liveGame(): void
    {
        $game = $this->game('serrano', 'vinhedo', 'Semifinal, ida', now()->subMinutes(85), '4-3-3', '4-4-2', 'Anderson Daronco Filho');
        $game->update([
            'status' => GameStatus::SecondHalf,
            'period_started_at' => now()->subMinutes(21)->subSeconds(20),
            'stats' => [
                'home' => ['possession' => 54, 'shots' => 11, 'shots_on_target' => 5, 'corners' => 6, 'fouls' => 12, 'offsides' => 2],
                'away' => ['possession' => 46, 'shots' => 8, 'shots_on_target' => 3, 'corners' => 3, 'fouls' => 14, 'offsides' => 1],
            ],
        ]);

        $h = 'serrano';
        $a = 'vinhedo';
        $first = GameStatus::FirstHalf;
        $second = GameStatus::SecondHalf;

        $this->events($game, [
            [$first, 1, null, EventType::Whistle, null, null, null, 'Rola a bola! Começa a partida.'],
            [$first, 4, null, EventType::Comment, null, null, null, 'Real Vinhedo começa com a posse, trocando passes no campo de defesa e esperando o Serrano sair.'],
            [$first, 9, null, EventType::Chance, $h, 9, null, 'Jonas Ferrari gira em cima do zagueiro e chuta cruzado. A bola passa raspando a trave!'],
            [$first, 17, null, EventType::YellowCard, $a, 5, null, 'Cartão amarelo para Elias Tonet, que chegou atrasado em Thiago Valduga.'],
            [$first, 23, null, EventType::Goal, $h, 9, 10, 'GOOOL do Serrano FC! Thiago Valduga enfia a bola entre os zagueiros e Jonas Ferrari toca por baixo do goleiro.'],
            [$first, 31, null, EventType::Save, $a, 1, null, 'Defesaça de Marcelo Pizzato! Kauã Spiandorello bateu colocado e o goleiro foi buscar no ângulo.'],
            [$first, 38, null, EventType::Goal, $a, 10, 7, 'GOOOL do Real Vinhedo! Breno Tessari cruza rasteiro e Leo Carraro chega batendo de primeira. Tudo igual na Montanha.'],
            [$first, 44, null, EventType::Comment, null, null, null, 'Jogo truncado no meio-campo, muitas faltas nos últimos minutos.'],
            [$first, 45, 2, EventType::Whistle, null, null, null, 'Fim do primeiro tempo.'],
            [$second, 46, null, EventType::Whistle, null, null, null, 'Bola rolando para o segundo tempo!'],
            [$second, 46, null, EventType::Substitution, $a, 19, 9, 'Substituição no Real Vinhedo: entra Wesley Morandi, sai Fernando Vanin.'],
            [$second, 51, null, EventType::Var, null, null, null, 'O árbitro vai ao VAR para revisar um possível toque de mão na área do Real Vinhedo.'],
            [$second, 53, null, EventType::PenaltyGoal, $h, 10, null, 'GOOOL do Serrano FC! Thiago Valduga desloca o goleiro e converte o pênalti. Serrano na frente de novo.'],
            [$second, 58, null, EventType::YellowCard, $h, 4, null, 'Cartão amarelo para o capitão Diego Fontana, que puxou Wesley Morandi no contra-ataque.'],
            [$second, 61, null, EventType::Substitution, $h, 19, 11, 'Substituição no Serrano FC: entra Alan Perini, sai Vitinho Bergamo.'],
            [$second, 64, null, EventType::Chance, $a, 19, null, 'Wesley Morandi recebe livre na entrada da área e manda por cima! Que chance do empate.'],
            [$second, 66, null, EventType::Comment, null, null, null, 'Real Vinhedo adianta as linhas e pressiona a saída de bola do Serrano.'],
        ]);
    }

    /** First leg of the other semifinal, already played. */
    private function finishedGame(): void
    {
        $kickoff = Carbon::parse('16:00', config('lanceaovivo.timezone'))->subDays(3)->utc();
        $game = $this->game('pampa', 'litoral', 'Semifinal, ida', $kickoff, '4-3-3', '4-4-2', 'Rafael Klein');
        $game->update([
            'status' => GameStatus::Finished,
            'stats' => [
                'home' => ['possession' => 58, 'shots' => 15, 'shots_on_target' => 7, 'corners' => 7, 'fouls' => 10, 'offsides' => 3],
                'away' => ['possession' => 42, 'shots' => 6, 'shots_on_target' => 2, 'corners' => 2, 'fouls' => 17, 'offsides' => 0],
            ],
        ]);

        $h = 'pampa';
        $a = 'litoral';
        $first = GameStatus::FirstHalf;
        $second = GameStatus::SecondHalf;

        $this->events($game, [
            [$first, 1, null, EventType::Whistle, null, null, null, 'Rola a bola! Começa a partida.'],
            [$first, 12, null, EventType::Goal, $h, 9, 8, 'GOOOL do Atlético Pampa! Leonardo Furtado lança e Rogério Pires domina no peito antes de fuzilar.'],
            [$first, 34, null, EventType::Goal, $a, 10, null, 'GOOOL do União Litoral! Mauro Kuhn cobra falta por cima da barreira, sem chance para Saldanha.'],
            [$first, 45, 1, EventType::Whistle, null, null, null, 'Fim do primeiro tempo.'],
            [$second, 46, null, EventType::Whistle, null, null, null, 'Bola rolando para o segundo tempo!'],
            [$second, 59, null, EventType::RedCard, $a, 4, null, 'Cartão vermelho direto para Ronaldo Mello, que derrubou Nathan Cabral como último homem.'],
            [$second, 71, null, EventType::PenaltyGoal, $h, 10, null, 'GOOOL do Atlético Pampa! Paulo Vargas bate forte no meio do gol e desempata.'],
            [$second, 88, null, EventType::Goal, $h, 11, 7, 'GOOOL do Atlético Pampa! Nathan Cabral arranca pela direita e Danilo Farias só empurra para as redes.'],
            [$second, 90, 3, EventType::Whistle, null, null, null, 'Fim de jogo! Atlético Pampa 3 x 1 União Litoral.'],
        ]);
    }

    private function upcomingGames(): void
    {
        $tz = config('lanceaovivo.timezone');

        $this->game('litoral', 'pampa', 'Semifinal, volta', Carbon::parse('16:00', $tz)->addDays(4)->utc(), '4-4-2', '4-3-3', 'Paulo Roberto Mendes');
        $this->game('vinhedo', 'serrano', 'Semifinal, volta', Carbon::parse('20:30', $tz)->addDays(7)->utc(), '4-2-3-1', '4-3-3', 'Leandro Vuaden Neto');
    }

    private function game(string $home, string $away, string $round, CarbonInterface $kickoff, string $homeFormation, string $awayFormation, string $referee): Game
    {
        $game = Game::create([
            'home_team_id' => $this->teams[$home]->id,
            'away_team_id' => $this->teams[$away]->id,
            'competition' => 'Copa Serra Gaúcha',
            'round' => $round,
            'venue' => self::CLUBS[$home]['venue'],
            'referee' => $referee,
            'kickoff_at' => $kickoff,
            'status' => GameStatus::Scheduled,
            'home_formation' => $homeFormation,
            'away_formation' => $awayFormation,
            'stats' => Game::defaultStats(),
        ]);

        foreach ([[$home, $homeFormation], [$away, $awayFormation]] as [$key, $formation]) {
            $team = $this->teams[$key];
            $lineup = LineupBuilder::suggest($team, $formation);
            // The number 4 wears the armband at Serrano and Pampa, the 10 elsewhere.
            $captainNumber = in_array($key, ['serrano', 'pampa'], true) ? 4 : 10;
            $captain = $team->players()->where('number', $captainNumber)->value('id');
            LineupBuilder::save($game, $team->id, $lineup['starters'], $lineup['bench'], in_array($captain, $lineup['starters'], true) ? $captain : null);
        }

        return $game;
    }

    /**
     * @param  list<array{0: GameStatus, 1: int, 2: int|null, 3: EventType, 4: string|null, 5: int|null, 6: int|null, 7: string}>  $events
     */
    private function events(Game $game, array $events): void
    {
        $clock = $game->kickoff_at->copy();

        foreach ($events as [$period, $minute, $extra, $type, $club, $number, $relatedNumber, $text]) {
            $team = $club ? $this->teams[$club] : null;
            $player = fn (?int $n) => $team && $n ? Player::where('team_id', $team->id)->where('number', $n)->value('id') : null;

            // Rough wall-clock time for each moment: 15 minutes of interval after the first half.
            $at = $clock->copy()->addMinutes($minute + ($extra ?? 0) + ($period === GameStatus::SecondHalf ? 15 : 0));

            $event = $game->events()->create([
                'type' => $type,
                'period' => $period,
                'minute' => $minute,
                'extra_minute' => $extra,
                'team_id' => $team?->id,
                'player_id' => $player($number),
                'related_player_id' => $player($relatedNumber),
                'text' => $text,
            ]);
            $event->forceFill(['created_at' => $at, 'updated_at' => $at])->saveQuietly();
        }

        $game->recalculateScore();
    }
}
