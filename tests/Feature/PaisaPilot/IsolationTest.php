<?php

namespace Tests\Feature\PaisaPilot;

use App\Models\User;
use App\Services\ApiTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** The module and the clinic system must not be able to use each other. */
class IsolationTest extends PaisaPilotTestCase
{
    public function test_no_pp_table_refers_to_a_clinic_table(): void
    {
        $tables = array_filter(Schema::getTableListing(schemaQualified: false), fn ($t) => str_starts_with($t, 'pp_'));
        $this->assertNotEmpty($tables);
        foreach ($tables as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                $this->assertStringStartsWith('pp_', $key['foreign_table'], $table);
            }
        }
    }

    public function test_pp_routes_use_only_their_own_middleware(): void
    {
        $routes = collect(Route::getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/pp'));
        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                $this->assertStringStartsWith('App\\PaisaPilot\\', $middleware, $route->uri());
            }
        }
    }

    public function test_tokens_do_not_cross_over(): void
    {
        [$token] = $this->account();
        $clinicTables = DB::table('users')->count();
        $this->assertSame(0, $clinicTables, 'registering must not create a clinic user');

        $this->withHeader('Authorization', "Bearer $token")->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertGuest('web');
        $this->pp('GET', 'me', null, '1|'.str_repeat('b', 40))->assertUnauthorized();
    }

    public function test_clinic_sign_in_and_clinic_token_do_not_open_pp(): void
    {
        [, $clinic] = app(ApiTokenService::class)->issue(User::factory()->create(), 'phone');
        $this->actingAs(User::factory()->create());
        $this->pp('GET', 'me')->assertUnauthorized();
        $this->pp('GET', 'me', null, $clinic)->assertUnauthorized();
    }

    public function test_clinic_errors_keep_their_own_shape(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized()->assertJsonStructure(['message'])->assertJsonMissingPath('error');
        $this->getJson('/api/nothing')->assertNotFound()->assertJsonStructure(['message'])->assertJsonMissingPath('error');
    }
}
