<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\IssuesApiKeys;
use Tests\TestCase;

/**
 * Alcances por API Key: recortan los permisos del dueño, nunca los amplían,
 * y se pueden cambiar sin reemitir la clave.
 */
final class ApiKeyScopesTest extends TestCase
{
    use IssuesApiKeys;
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $adminHeaders;

    private int $editorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLabRbac();
        $this->makeUserWithKey('manager@lab.test', 'ADMIN');
        $this->adminHeaders = ['Authorization' => 'Basic '.base64_encode('manager@lab.test:secreta123')];
        $this->editorId = $this->makeUserWithKey('editor@lab.test', 'EDITOR')['id'];
    }

    /**
     * @param list<string>|null $scopes
     * @return array{id: int, plain: string}
     */
    private function issueFor(int $userId, ?array $scopes): array
    {
        $payload = ['user_id' => $userId, 'label' => 'Prueba de alcances'];

        if ($scopes !== null) {
            $payload['scopes'] = $scopes;
        }

        $issued = $this->postJson('/api/auth/api-key/issue', $payload, $this->adminHeaders)->assertCreated()->json();

        return ['id' => $issued['key']['id'], 'plain' => $issued['plain']];
    }

    private function createTicket(): int
    {
        return (int) $this->postJson('/api/tickets', ['title' => 'Ticket de prueba'], $this->adminHeaders)->assertCreated()->json('id');
    }

    public function test_sin_alcances_la_clave_puede_todo_lo_que_puede_su_dueno(): void
    {
        $key = $this->issueFor($this->editorId, null);

        $this->assertNull($this->postJson('/api/auth/api-key/login', ['key' => $key['plain']])->assertOk()->json('scopes'));
        $this->getJson('/api/tickets', $this->keyHeaders($key['plain']))->assertOk();
        $this->postJson('/api/tickets', ['title' => 'Creado con key'], $this->keyHeaders($key['plain']))->assertCreated();
    }

    public function test_una_clave_de_solo_lectura_no_puede_escribir_aunque_su_dueno_si(): void
    {
        $key = $this->issueFor($this->editorId, ['READ']);

        $this->getJson('/api/tickets', $this->keyHeaders($key['plain']))->assertOk();
        $this->postJson('/api/tickets', ['title' => 'No debe crearse'], $this->keyHeaders($key['plain']))
            ->assertForbidden()
            ->assertJsonPath('layer', 'rbac')
            ->assertJsonPath('detail', 'La API Key no incluye el permiso WRITE.');
    }

    public function test_los_alcances_se_cambian_sin_reemitir_y_surten_efecto_de_inmediato(): void
    {
        $key = $this->issueFor($this->editorId, ['READ']);
        $headers = $this->keyHeaders($key['plain']);

        $this->postJson('/api/tickets', ['title' => 'Antes'], $headers)->assertForbidden();

        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => ['READ', 'WRITE']], $this->adminHeaders)
            ->assertOk()->assertJsonPath('scopes', ['READ', 'WRITE']);
        $this->postJson('/api/tickets', ['title' => 'Después'], $headers)->assertCreated();

        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => ['READ']], $this->adminHeaders)->assertOk();
        $this->postJson('/api/tickets', ['title' => 'De nuevo no'], $headers)->assertForbidden();

        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => null], $this->adminHeaders)
            ->assertOk()->assertJsonPath('scopes', null);
        $this->postJson('/api/tickets', ['title' => 'Sin restricción'], $headers)->assertCreated();
    }

    public function test_la_clave_nunca_supera_a_su_dueno(): void
    {
        $key = $this->issueFor($this->editorId, ['READ', 'WRITE', 'DELETE']);
        $ticketId = $this->createTicket();

        // El dueño es EDITOR (sin DELETE): el alcance DELETE no le da más poder.
        $this->deleteJson("/api/tickets/{$ticketId}", [], $this->keyHeaders($key['plain']))
            ->assertForbidden()->assertJsonPath('detail', 'Sin permiso DELETE.');
    }

    public function test_si_el_dueno_pierde_el_rol_la_clave_lo_refleja(): void
    {
        $key = $this->issueFor($this->editorId, null);
        $headers = $this->keyHeaders($key['plain']);

        $this->postJson('/api/tickets', ['title' => 'Con rol'], $headers)->assertCreated();
        $this->deleteJson("/api/users/{$this->editorId}/roles/EDITOR")->assertNoContent();
        $this->postJson('/api/tickets', ['title' => 'Sin rol'], $headers)->assertForbidden();
    }

    public function test_login_informa_alcances_y_permisos_efectivos(): void
    {
        $key = $this->issueFor($this->editorId, ['READ', 'DELETE']);

        $this->postJson('/api/auth/api-key/login', ['key' => $key['plain']])
            ->assertOk()
            ->assertJsonPath('key_id', $key['id'])
            ->assertJsonPath('label', 'Prueba de alcances')
            ->assertJsonPath('scopes', ['READ', 'DELETE'])
            ->assertJsonPath('role_permissions', ['READ', 'WRITE'])
            ->assertJsonPath('permissions', ['READ'])
            ->assertJsonPath('roles.0.name', 'EDITOR');
    }

    public function test_users_me_con_clave_restringida_devuelve_los_permisos_efectivos(): void
    {
        $key = $this->issueFor($this->editorId, ['READ']);

        $this->getJson('/api/users/me', $this->keyHeaders($key['plain']))
            ->assertOk()->assertJsonPath('permissions', ['READ']);
    }

    public function test_valida_los_alcances_al_emitir_y_al_cambiar(): void
    {
        $this->postJson('/api/auth/api-key/issue', [
            'user_id' => $this->editorId, 'label' => 'x', 'scopes' => ['NO_EXISTE'],
        ], $this->adminHeaders)->assertUnprocessable();
        $this->postJson('/api/auth/api-key/issue', [
            'user_id' => $this->editorId, 'label' => 'x', 'scopes' => [],
        ], $this->adminHeaders)->assertUnprocessable();

        $key = $this->issueFor($this->editorId, ['READ']);
        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => ['NO_EXISTE']], $this->adminHeaders)->assertUnprocessable();
        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => []], $this->adminHeaders)->assertUnprocessable();
        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", [], $this->adminHeaders)->assertUnprocessable();
        $this->putJson('/api/auth/api-key/999999/scopes', ['scopes' => ['READ']], $this->adminHeaders)->assertNotFound();
    }

    public function test_solo_un_admin_cambia_alcances_y_una_clave_revocada_no_se_modifica(): void
    {
        $key = $this->issueFor($this->editorId, ['READ']);

        // Una clave de EDITOR (sin ADMIN) no puede cambiar alcances, ni siquiera los suyos.
        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => ['READ', 'WRITE']], $this->keyHeaders($key['plain']))
            ->assertForbidden();

        $this->postJson("/api/auth/api-key/revoke/{$key['id']}", [], $this->adminHeaders)->assertNoContent();
        $this->putJson("/api/auth/api-key/{$key['id']}/scopes", ['scopes' => ['READ', 'WRITE']], $this->adminHeaders)
            ->assertStatus(409)->assertJsonPath('error', 'already_revoked');
        $this->assertSame(['READ'], json_decode((string) DB::table('api_keys')->where('id', $key['id'])->value('scopes'), true));
    }
}
