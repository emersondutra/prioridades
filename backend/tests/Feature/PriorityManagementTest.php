<?php

namespace Tests\Feature;

use App\Models\Concessionaire;
use App\Models\Meeting;
use App\Models\PriorityStatus;
use App\Models\ProcessPriority;
use App\Models\ReportingDirectorate;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PriorityManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_is_available(): void
    {
        $this->getJson('/api/health')->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_login_returns_only_teams_for_the_authenticated_user(): void
    {
        [$user, $team] = $this->createTeamWithUser();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'correct horse battery',
        ])->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('teams.0.id', $team->id)
            ->assertJsonPath('teams.0.role', 'owner')
            ->assertJsonStructure(['token']);
    }

    public function test_team_member_cannot_read_another_teams_priority_record(): void
    {
        [$user, $team] = $this->createTeamWithUser();
        $otherTeam = Team::create(['name' => 'Outra equipe']);
        $otherStatus = PriorityStatus::create([
            'team_id' => $otherTeam->id,
            'name' => 'Em andamento',
            'slug' => 'em-andamento',
        ]);
        $priority = ProcessPriority::create([
            'team_id' => $otherTeam->id,
            'process_number' => '00000.000001/2026-00',
            'subject' => 'Restrito',
            'status_id' => $otherStatus->id,
        ]);

        Sanctum::actingAs($user);
        $this->withHeader('X-Team-Id', (string) $team->id)
            ->getJson("/api/priorities/{$priority->id}")
            ->assertNotFound();
    }

    public function test_priority_creation_saves_requested_fields_links_and_audit_entry(): void
    {
        [$user, $team] = $this->createTeamWithUser();
        $status = PriorityStatus::create([
            'team_id' => $team->id,
            'name' => 'Em andamento',
            'slug' => 'em-andamento',
        ]);
        $directorate = ReportingDirectorate::create([
            'team_id' => $team->id,
            'acronym' => 'DPR',
            'name' => 'Diretoria de Processos',
        ]);
        $concessionaire = Concessionaire::create([
            'team_id' => $team->id,
            'name' => 'Concessionária Exemplo',
            'acronym' => 'CE',
            'cnpj' => '12345678000195',
            'active' => true,
        ]);
        $meeting = Meeting::create([
            'team_id' => $team->id,
            'type' => 'publica',
            'meeting_at' => '2026-12-30 10:00:00',
            'title' => 'Reunião de acompanhamento',
            'status' => 'agendada',
        ]);

        Sanctum::actingAs($user);
        $response = $this->withHeader('X-Team-Id', (string) $team->id)->postJson('/api/priorities', [
            'process_number' => '00000.000001/2026-00',
            'subject' => 'Manutenção da concessão',
            'description' => 'Descrição do processo',
            'responsible' => 'Responsável principal',
            'responsible_management' => 'Gerência A',
            'responsible_collaborator' => 'Colaborador B',
            'impediments' => 'Aguardando documento',
            'status_id' => $status->id,
            'justification' => 'Prazo institucional',
            'due_date' => '2026-12-30',
            'reporting_directorate_id' => $directorate->id,
            'concessionaire_ids' => [$concessionaire->id],
            'meeting_ids' => [$meeting->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subject', 'Manutenção da concessão')
            ->assertJsonPath('data.responsible_management', 'Gerência A')
            ->assertJsonPath('data.responsible_collaborator', 'Colaborador B');
        $this->assertDatabaseHas('priority_process_concessionaire', [
            'concessionaire_id' => $concessionaire->id,
        ]);
        $this->assertDatabaseHas('meeting_priority_process', [
            'meeting_id' => $meeting->id,
            'priority_process_id' => $response->json('data.id'),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'team_id' => $team->id,
            'user_id' => $user->id,
            'auditable_type' => 'process_priority',
            'action' => 'created',
        ]);
    }

    public function test_member_cannot_change_team_status_options(): void
    {
        $team = Team::create(['name' => 'Equipe']);
        $user = User::create([
            'name' => 'Membro',
            'email' => 'member@example.org',
            'password' => 'correct horse battery',
        ]);
        $team->users()->attach($user, ['role' => 'member']);

        Sanctum::actingAs($user);
        $this->withHeader('X-Team-Id', (string) $team->id)
            ->postJson('/api/statuses', ['name' => 'Em análise'])
            ->assertForbidden();
    }

    public function test_process_search_uses_server_side_wssei_token_and_maps_documented_fields(): void
    {
        [$user, $team] = $this->createTeamWithUser();
        config([
            'services.wssei.base_url' => 'https://sei.example.org/sei/modulos/wssei/controlador_ws.php/api/v2',
            'services.wssei.token' => 'server-only-token',
        ]);
        Http::fake([
            'sei.example.org/*' => Http::response([
                'sucesso' => true,
                'data' => [[
                    'idProcedimento' => '51',
                    'protocoloFormatadoProcedimento' => '00000.000051/2026-00',
                    'nomeTipoProcedimento' => 'Acompanhamento de concessão',
                ]],
            ]),
        ]);

        Sanctum::actingAs($user);
        $this->withHeader('X-Team-Id', (string) $team->id)
            ->getJson('/api/processes/search?q=concessao')
            ->assertOk()
            ->assertJsonPath('data.0.sei_id', '51')
            ->assertJsonPath('data.0.process_number', '00000.000051/2026-00')
            ->assertJsonMissing(['token' => 'server-only-token']);

        Http::assertSent(fn ($request): bool => $request->hasHeader('token', 'server-only-token')
            && str_contains($request->url(), '/processo/pesquisar')
            && $request['buscaRapida'] === 'concessao');
    }

    public function test_process_search_reports_missing_wssei_configuration(): void
    {
        [$user, $team] = $this->createTeamWithUser();
        config(['services.wssei.base_url' => '', 'services.wssei.token' => '']);

        Sanctum::actingAs($user);
        $this->withHeader('X-Team-Id', (string) $team->id)
            ->getJson('/api/processes/search?q=processo')
            ->assertStatus(503)
            ->assertJsonPath('message', 'A integração WSSEI ainda não foi configurada pelo administrador.');
    }

    /**
     * @return array{User, Team}
     */
    private function createTeamWithUser(): array
    {
        $team = Team::create(['name' => 'Equipe de teste']);
        $user = User::create([
            'name' => 'Pessoa de teste',
            'email' => 'test@example.org',
            'password' => 'correct horse battery',
        ]);
        $team->users()->attach($user, ['role' => 'owner']);

        return [$user, $team];
    }
}

