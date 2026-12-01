<?php

namespace Tests\Feature;

use App\Enums\CrestShape;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamCrestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
        $this->actingAs(User::factory()->create());
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Serrano FC',
            'short_name' => 'ser',
            'city' => 'Caxias do Sul',
            'coach' => null,
            'primary_color' => '#0f3d2e',
            'secondary_color' => '#ffffff',
            'crest_shape' => 'classic',
            'crest_source' => 'none',
            ...$overrides,
        ];
    }

    public function test_create_page_offers_the_crest_shapes(): void
    {
        $this->get(route('admin.teams.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/teams/Edit')
                ->has('crestShapes', count(CrestShape::cases()))
                ->where('crestShapes.0', ['value' => 'classic', 'label' => 'Clássico']));

        $this->assertGreaterThanOrEqual(5, count(CrestShape::cases()));
    }

    public function test_a_team_is_created_with_a_shape_and_no_image(): void
    {
        $this->post(route('admin.teams.store'), $this->payload(['crest_shape' => 'hexagon']))->assertRedirect();

        $team = Team::sole();
        $this->assertSame(CrestShape::Hexagon, $team->crest_shape);
        $this->assertSame('SER', $team->short_name);
        $this->assertNull($team->toSummary()['crest_url']);
    }

    public function test_an_unknown_shape_is_rejected(): void
    {
        $this->post(route('admin.teams.store'), $this->payload(['crest_shape' => 'star']))
            ->assertSessionHasErrors('crest_shape');

        $this->assertDatabaseCount('teams', 0);
    }

    public function test_an_uploaded_crest_is_stored_and_served(): void
    {
        $this->post(route('admin.teams.store'), $this->payload([
            'crest_source' => 'upload',
            'crest_file' => UploadedFile::fake()->image('escudo.png', 200, 230),
        ]))->assertRedirect();

        $team = Team::sole();
        Storage::disk('public')->assertExists($team->crest_path);
        $this->assertSame('/storage/'.$team->crest_path, $team->toSummary()['crest_url']);
        $this->assertNull($team->crest_link);
    }

    public function test_upload_without_a_file_is_required_only_when_there_is_no_saved_image(): void
    {
        $this->post(route('admin.teams.store'), $this->payload(['crest_source' => 'upload']))
            ->assertSessionHasErrors(['crest_file' => 'Escolha uma imagem para o escudo oficial.']);

        $path = UploadedFile::fake()->image('a.png')->store('crests', 'public');
        $team = Team::factory()->create(['crest_path' => $path]);

        $this->put(route('admin.teams.update', $team), $this->payload(['crest_source' => 'upload', 'crest_shape' => 'round']))
            ->assertSessionHasNoErrors();

        $team->refresh();
        $this->assertSame($path, $team->crest_path);
        $this->assertSame(CrestShape::Round, $team->crest_shape);
        Storage::disk('public')->assertExists($path);
    }

    public function test_non_images_and_svg_are_rejected(): void
    {
        $this->post(route('admin.teams.store'), $this->payload([
            'crest_source' => 'upload',
            'crest_file' => UploadedFile::fake()->create('escudo.svg', 4, 'image/svg+xml'),
        ]))->assertSessionHasErrors('crest_file');

        $this->post(route('admin.teams.store'), $this->payload([
            'crest_source' => 'upload',
            'crest_file' => UploadedFile::fake()->create('escudo.pdf', 4, 'application/pdf'),
        ]))->assertSessionHasErrors('crest_file');
    }

    public function test_a_linked_crest_replaces_an_uploaded_one(): void
    {
        $path = UploadedFile::fake()->image('a.png')->store('crests', 'public');
        $team = Team::factory()->create(['crest_path' => $path]);

        $this->put(route('admin.teams.update', $team), $this->payload([
            'crest_source' => 'link',
            'crest_link' => 'https://example.com/escudo.png',
        ]))->assertSessionHasNoErrors();

        $team->refresh();
        $this->assertNull($team->crest_path);
        $this->assertSame('https://example.com/escudo.png', $team->toSummary()['crest_url']);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_the_link_must_be_an_http_url(): void
    {
        $team = Team::factory()->create();

        $this->put(route('admin.teams.update', $team), $this->payload(['crest_source' => 'link']))
            ->assertSessionHasErrors(['crest_link' => 'Cole o link da imagem do escudo oficial.']);

        $this->put(route('admin.teams.update', $team), $this->payload([
            'crest_source' => 'link',
            'crest_link' => 'javascript:alert(1)',
        ]))->assertSessionHasErrors('crest_link');
    }

    public function test_choosing_no_image_removes_the_official_crest(): void
    {
        $path = UploadedFile::fake()->image('a.png')->store('crests', 'public');
        $team = Team::factory()->create(['crest_path' => $path]);

        $this->put(route('admin.teams.update', $team), $this->payload(['crest_source' => 'none']))
            ->assertSessionHasNoErrors();

        $team->refresh();
        $this->assertNull($team->crest_path);
        $this->assertNull($team->crest_link);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_deleting_a_team_deletes_its_crest_file(): void
    {
        $path = UploadedFile::fake()->image('a.png')->store('crests', 'public');
        $team = Team::factory()->create(['crest_path' => $path]);

        $this->delete(route('admin.teams.destroy', $team))->assertRedirect();

        Storage::disk('public')->assertMissing($path);
    }

    public function test_edit_page_exposes_the_link_for_the_form(): void
    {
        $team = Team::factory()->create(['crest_shape' => 'crown', 'crest_link' => 'https://example.com/e.png']);

        $this->get(route('admin.teams.edit', $team))
            ->assertInertia(fn (Assert $page) => $page
                ->where('team.crest_shape', 'crown')
                ->where('team.crest_link', 'https://example.com/e.png')
                ->where('team.crest_url', 'https://example.com/e.png'));
    }
}
