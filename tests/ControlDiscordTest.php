<?php

// Tests de l'extension, joués dans un panel Pelican de développement (voir tests/lancer.sh). Wings est simulé.

use App\Enums\ServerState;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Server;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use JeanD56\ControlDiscord\Providers\ControlDiscordServiceProvider;

const JETON = 'jeton-de-test-jeton-de-test-jeton-de-test';
const COMPTE = '123456789012345678';
const API = '/api/control-discord/v1/serveurs';

beforeEach(function () {
    // Le panel ne charge aucune extension pendant ses tests : chargée ici comme le fait PluginService.
    (require base_path('vendor/autoload.php'))->setPsr4('JeanD56\\ControlDiscord\\', base_path('plugins/control-discord/src/'));
    config()->set('control-discord', ['jeton_sha256' => hash('sha256', JETON)]);
    app()->register(ControlDiscordServiceProvider::class);
    Http::preventStrayRequests();
});

function relier(User $utilisateur, mixed $compte = COMPTE): User
{
    $utilisateur->update(['oauth' => ['discord' => $compte]]);

    return $utilisateur;
}

/** Wings simulé : même état pour tous les serveurs. */
function wings(Server $serveur, string $etat = 'running', int $codeAction = 202): void
{
    $entetes = ['User-Agent' => 'Pelican Wings/v1.0.0 (id:' . $serveur->node->daemon_token_id . ')'];
    $mesures = ['memory_bytes' => 1500, 'cpu_absolute' => 42.5, 'disk_bytes' => 9000, 'uptime' => 61000,
        'network' => ['rx_bytes' => 10, 'tx_bytes' => 20]];
    Http::fake([
        '*/power' => Http::response(null, $codeAction, $entetes),
        '*/api/servers' => Http::response([['configuration' => ['uuid' => $serveur->uuid], 'state' => $etat, 'utilization' => $mesures]], 200, $entetes),
        '*/api/servers/*' => Http::response(['state' => $etat, 'utilization' => $mesures], 200, $entetes),
    ]);
}

function agir(Server $serveur, string $action, array $autres = [])
{
    return test()->withToken(JETON)->postJson(API . "/$serveur->uuid/actions", ['action' => $action, 'compte' => COMPTE, ...$autres]);
}

function rienEnvoye(): void
{
    Http::assertNotSent(fn ($requete) => str_ends_with($requete->url(), '/power'));
}

it('refuse sans le bon jeton, et sans jeton configuré', function () {
    $this->getJson(API)->assertStatus(401);
    $this->withToken('autre')->getJson(API)->assertStatus(401);
    $this->withToken(hash('sha256', JETON))->getJson(API)->assertStatus(401);

    config()->set('control-discord.jeton_sha256', '');
    $this->withToken('')->getJson(API)->assertStatus(503);
});

it('décrit les serveurs, leurs mesures et les actions possibles', function () {
    [, $serveur] = generateTestAccount();
    wings($serveur);

    $this->withToken(JETON)->getJson(API)->assertOk()
        ->assertJsonPath('api', 1)
        ->assertJsonPath('serveurs.0.id', $serveur->uuid)
        ->assertJsonPath('serveurs.0.etat', 'running')
        ->assertJsonPath('serveurs.0.actions', ['redemarrer', 'arreter'])
        ->assertJsonPath('serveurs.0.mesures', ['processeur' => 42.5, 'memoire' => 1500, 'stockage' => 9000, 'reseau_recu' => 10,
            'reseau_envoye' => 20, 'duree' => 61]);
});

it('reste lisible quand la machine ne répond pas ou que le serveur est suspendu', function () {
    [, $serveur] = generateTestAccount();
    Http::fake(fn () => throw new ConnectionException('éteinte'));
    $this->withToken(JETON)->getJson(API)->assertOk()
        ->assertJsonPath('serveurs.0.etat', 'missing')->assertJsonPath('serveurs.0.mesures', null)->assertJsonPath('serveurs.0.actions', []);

    $serveur->update(['status' => ServerState::Suspended]);
    $this->withToken(JETON)->getJson(API)->assertOk()->assertJsonPath('serveurs.0.etat', 'bloque');
});

it('laisse le propriétaire agir, à son nom', function (string $action, string $signal, string $etat) {
    [$proprietaire, $serveur] = generateTestAccount();
    relier($proprietaire);
    wings($serveur, $etat);

    agir($serveur, $action)->assertOk()->assertJson(['fait' => true]);

    Http::assertSent(fn ($r) => str_ends_with($r->url(), "/api/servers/$serveur->uuid/power") && $r['action'] === $signal);
    $trace = ActivityLog::where('event', "server:power.$signal")->sole();
    expect($trace->actor->is($proprietaire))->toBeTrue();
})->with([['demarrer', 'start', 'offline'], ['redemarrer', 'restart', 'running'], ['arreter', 'stop', 'running']]);

it('vérifie sans agir', function () {
    [$proprietaire, $serveur] = generateTestAccount();
    relier($proprietaire);
    wings($serveur);

    agir($serveur, 'arreter', ['verifier' => true])->assertOk()->assertJson(['fait' => false]);
    rienEnvoye();
});

it('contrôle le droit de chaque bouton pour un sous-utilisateur', function (string $droit, array $permis) {
    [$invite, $serveur] = generateTestAccount([$droit]);
    relier($invite);

    foreach (['demarrer' => 'offline', 'redemarrer' => 'running', 'arreter' => 'running'] as $action => $etat) {
        Http::swap(new Illuminate\Http\Client\Factory());
        Http::macro('daemon', fn ($node) => Http::acceptJson()->withToken($node->daemon_token)->baseUrl($node->getConnectionAddress()));
        wings($serveur, $etat);
        $reponse = agir($serveur, $action);
        if (in_array($action, $permis, true)) {
            $reponse->assertOk();
        } else {
            $reponse->assertStatus(403)->assertJsonPath('code', 'droit_refuse');
            rienEnvoye();
        }
    }
})->with([
    ['control.start', ['demarrer']],
    ['control.restart', ['redemarrer']],
    ['control.stop', ['arreter']],
    ['control.console', []],
]);

it('applique aussitôt un droit retiré', function () {
    [$invite, $serveur] = generateTestAccount(['control.stop']);
    relier($invite);
    wings($serveur);
    agir($serveur, 'arreter', ['verifier' => true])->assertOk();

    $serveur->subusers()->first()->update(['permissions' => ['control.start']]);
    Illuminate\Support\Facades\Context::flush();   // gardé le temps d'une requête par le panel
    agir($serveur, 'arreter')->assertStatus(403);
    rienEnvoye();
});

it('refuse un compte Pelican sans lien avec le serveur, et accepte un administrateur', function () {
    [, $serveur] = generateTestAccount();
    [$autre] = generateTestAccount();   // propriétaire d'un autre serveur
    relier($autre);
    wings($serveur);
    agir($serveur, 'arreter')->assertStatus(403)->assertJsonPath('code', 'droit_refuse');
    rienEnvoye();

    $autre->syncRoles(Role::getRootAdmin());
    Illuminate\Support\Facades\Context::flush();
    agir($serveur, 'arreter')->assertOk();
});

it('refuse un compte Discord non relié, ambigu ou mal enregistré', function () {
    [$proprietaire, $serveur] = generateTestAccount();
    wings($serveur);
    agir($serveur, 'arreter')->assertStatus(403)->assertJsonPath('code', 'compte_inconnu');

    relier($proprietaire, [COMPTE]);
    agir($serveur, 'arreter')->assertStatus(403)->assertJsonPath('code', 'compte_inconnu');

    $proprietaire->update(['oauth' => ['github' => COMPTE]]);
    agir($serveur, 'arreter')->assertStatus(403)->assertJsonPath('code', 'compte_inconnu');

    relier($proprietaire);
    relier(User::factory()->create());
    agir($serveur, 'arreter')->assertStatus(403)->assertJsonPath('code', 'compte_ambigu');
    rienEnvoye();
});

it('refuse une demande mal formée', function (array $corps) {
    [$proprietaire, $serveur] = generateTestAccount();
    relier($proprietaire);
    wings($serveur);
    $this->withToken(JETON)->postJson(API . "/$serveur->uuid/actions", $corps)->assertStatus(422);
    rienEnvoye();
})->with([
    [['action' => 'kill', 'compte' => COMPTE]],
    [['action' => 'arreter']],
    [['action' => 'arreter', 'compte' => (int) COMPTE]],
    [['action' => 'arreter', 'compte' => '%']],
    [['action' => 'arreter', 'compte' => COMPTE . "\n1"]],
]);

it('refuse quand le serveur est suspendu, inconnu ou dans un état incompatible', function () {
    [$proprietaire, $serveur] = generateTestAccount();
    relier($proprietaire);
    wings($serveur, 'offline');
    agir($serveur, 'arreter')->assertStatus(409)->assertJsonPath('code', 'etat_incompatible');

    $serveur->update(['status' => ServerState::Suspended]);
    agir($serveur, 'demarrer')->assertStatus(409)->assertJsonPath('code', 'serveur_bloque');
    rienEnvoye();

    $serveur->uuid = '11111111-1111-4111-8111-111111111111';
    agir($serveur, 'demarrer')->assertStatus(404);
});

it('dit quand la machine ne répond pas ou refuse', function () {
    [$proprietaire, $serveur] = generateTestAccount();
    relier($proprietaire);
    wings($serveur, 'running', 500);
    agir($serveur, 'arreter')->assertStatus(502)->assertJsonPath('code', 'noeud_injoignable');
});
