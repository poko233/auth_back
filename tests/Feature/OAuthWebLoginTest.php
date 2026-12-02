<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExercisesOAuthFlow;
use Tests\Support\IssuesApiKeys;
use Tests\TestCase;

final class OAuthWebLoginTest extends TestCase
{
    use ExercisesOAuthFlow, IssuesApiKeys, RefreshDatabase;

    public function test_login_uses_server_client_and_supports_rotation_and_revocation(): void
    {
        $this->seedLabRbac();
        $fixture = $this->oauthFixture();
        config(['services.lab_oauth.client_id' => $fixture['client_id'], 'services.lab_oauth.client_secret' => $fixture['client_secret']]);
        $credentials = ['email' => $fixture['username'], 'password' => $fixture['password'], 'client_id' => 'ignored', 'client_secret' => 'ignored'];
        $pair = $this->postJson('/api/auth/oauth/login', $credentials)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->getJson('/api/users/me', $this->oauthHeadersFor($pair['access_token']))->assertOk()->assertJsonPath('permissions.0', 'READ');
        $this->getJson('/api/tickets', $this->oauthHeadersFor($pair['access_token']))->assertOk();
        $this->getJson('/api/tickets', $this->oauthHeadersFor('invalid'))->assertUnauthorized();
        $new = $this->postJson('/api/auth/oauth/refresh', ['refresh_token' => $pair['refresh_token']])->assertOk()->json();
        $this->getJson('/api/tickets', $this->oauthHeadersFor($pair['access_token']))->assertUnauthorized();
        $this->getJson('/api/tickets', $this->oauthHeadersFor($new['access_token']))->assertOk();
        $this->postJson('/api/auth/oauth/revoke', ['token' => $new['access_token']])->assertNoContent();
        $this->getJson('/api/tickets', $this->oauthHeadersFor($new['access_token']))->assertUnauthorized();
        $this->postJson('/api/auth/oauth/login', ['email' => $fixture['username'], 'password' => 'wrong'])->assertUnauthorized();
        config(['services.lab_oauth.client_secret' => '']);
        $this->postJson('/api/auth/oauth/login', $credentials)->assertStatus(503);
    }
}
