<?php

declare(strict_types=1);

namespace Tests\Feature\Ticketing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\IssuesApiKeys;
use Tests\TestCase;

/**
 * Permisos de los tres roles base sobre tickets: READ lee, WRITE crea y
 * modifica, DELETE elimina. Un 403 no debe dejar rastro en los datos.
 */
final class TicketRolePermissionsTest extends TestCase
{
    use IssuesApiKeys;
    use RefreshDatabase;

    /** @var array<string, string> */
    private array $admin;

    /** @var array<string, string> */
    private array $editor;

    /** @var array<string, string> */
    private array $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedLabRbac();

        $this->admin = $this->keyHeaders($this->makeUserWithKey('admin@lab.test', 'ADMIN')['key']);
        $this->editor = $this->keyHeaders($this->makeUserWithKey('editor@lab.test', 'EDITOR')['key']);
        $this->viewer = $this->keyHeaders($this->makeUserWithKey('viewer@lab.test', 'VIEWER')['key']);
    }

    private function createTicket(): int
    {
        return (int) $this->postJson('/api/tickets', ['title' => 'Original'], $this->admin)->assertCreated()->json('id');
    }

    public function test_viewer_solo_puede_leer(): void
    {
        $id = $this->createTicket();

        $this->getJson('/api/tickets', $this->viewer)->assertOk();
        $this->getJson("/api/tickets/{$id}", $this->viewer)->assertOk();
        $this->getJson("/api/tickets/{$id}/history", $this->viewer)->assertOk();

        $this->postJson('/api/tickets', ['title' => 'No debe crearse'], $this->viewer)
            ->assertForbidden()->assertJsonPath('layer', 'rbac');
        $this->putJson("/api/tickets/{$id}", ['title' => 'Modificado'], $this->viewer)->assertForbidden();
        $this->postJson("/api/tickets/{$id}/status", ['status' => 'IN_PROGRESS'], $this->viewer)->assertForbidden();
        $this->deleteJson("/api/tickets/{$id}", [], $this->viewer)->assertForbidden();

        // Nada cambió: el ticket sigue igual y solo existe el original.
        $this->getJson("/api/tickets/{$id}", $this->admin)
            ->assertOk()->assertJsonFragment(['title' => 'Original'])->assertJsonFragment(['status' => 'OPEN']);
        $this->getJson('/api/tickets', $this->admin)->assertOk()->assertJsonCount(1);
    }

    public function test_editor_lee_y_modifica_pero_no_elimina(): void
    {
        $id = $this->createTicket();

        $this->getJson('/api/tickets', $this->editor)->assertOk();
        $this->postJson('/api/tickets', ['title' => 'Creado por editor'], $this->editor)->assertCreated();
        $this->putJson("/api/tickets/{$id}", ['title' => 'Editado'], $this->editor)
            ->assertOk()->assertJsonFragment(['title' => 'Editado']);
        $this->postJson("/api/tickets/{$id}/status", ['status' => 'IN_PROGRESS'], $this->editor)
            ->assertOk()->assertJsonFragment(['status' => 'IN_PROGRESS']);

        $this->deleteJson("/api/tickets/{$id}", [], $this->editor)
            ->assertForbidden()->assertJsonPath('layer', 'rbac')->assertJsonPath('detail', 'Sin permiso DELETE.');
        $this->getJson("/api/tickets/{$id}", $this->admin)->assertOk();
    }

    public function test_admin_puede_todo_incluido_eliminar(): void
    {
        $id = $this->createTicket();

        $this->putJson("/api/tickets/{$id}", ['title' => 'Editado'], $this->admin)->assertOk();
        $this->postJson("/api/tickets/{$id}/status", ['status' => 'IN_PROGRESS'], $this->admin)->assertOk();
        $this->deleteJson("/api/tickets/{$id}", [], $this->admin)->assertNoContent();
        $this->getJson("/api/tickets/{$id}", $this->admin)->assertNotFound();
    }

    public function test_sin_credencial_no_hay_acceso(): void
    {
        $this->getJson('/api/tickets')->assertUnauthorized();
        $this->deleteJson('/api/tickets/1')->assertUnauthorized();
    }
}
