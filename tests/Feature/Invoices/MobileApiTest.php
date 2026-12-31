<?php

namespace Tests\Feature\Invoices;

use App\Models\AuthenticationEvent;
use App\Models\Client;
use App\Models\MobileAccessToken;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\QuotationFamily;
use App\Models\QuotationRevision;
use App\Models\RaBill;
use App\Models\RaBillingItem;
use App\Models\RaMeasurement;
use App\Models\Role;
use App\Models\User;
use App\Services\MobileTokenService;
use App\Services\ModuleConfigurationService;
use App\Services\RaBillingService;
use App\Services\RaBillService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = ['quotations.view_all', 'invoices.view', 'invoices.create', 'invoices.edit', 'invoices.submit', 'invoices.download'];

    private const BASE = '/api/mobile/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    // --- sign-in --------------------------------------------------------------

    public function test_a_phone_signs_in_through_the_website_and_signs_out(): void
    {
        $user = $this->userWith(self::ALL);
        $verifier = Str::random(64);
        $query = ['challenge' => $this->challenge($verifier), 'state' => Str::random(32), 'device' => 'Synthetic Phone'];

        $this->get('/mobile/connect?'.http_build_query($query))->assertRedirect(route('auth.microsoft.redirect'));
        $this->assertStringContainsString('/mobile/connect?', session('url.intended')); // Microsoft sign-in returns here.
        $this->post('/mobile/connect', $query)->assertRedirect(route('login'));

        $this->actingAs($user)->get('/mobile/connect?'.http_build_query($query))->assertOk()->assertSee('Continue as');
        $location = $this->post('/mobile/connect', $query)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('eliterabills://signed-in?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $returned);
        $this->assertSame($query['state'], $returned['state']);
        Auth::logout();

        $token = $this->postJson(self::BASE.'/token', ['code' => $returned['code'], 'verifier' => $verifier])->assertOk()->json('token');
        $this->assertDatabaseMissing('mobile_access_tokens', ['token_hash' => $token]);
        $this->assertDatabaseHas('mobile_access_tokens', ['token_hash' => hash('sha256', $token), 'device_name' => 'Synthetic Phone']);
        $this->postJson(self::BASE.'/token', ['code' => $returned['code'], 'verifier' => $verifier])->assertStatus(422); // Single use.

        $this->api($token, 'GET', '/me')->assertOk()->assertJsonPath('name', $user->name)->assertJsonPath('can.view', true);
        $this->api($token, 'DELETE', '/token')->assertOk();
        $this->api($token, 'GET', '/me')->assertUnauthorized();
        $this->assertSame(['mobile_signin_failed', 'mobile_signin_succeeded', 'mobile_signout_succeeded'], AuthenticationEvent::query()->orderBy('event')->pluck('event')->all());
    }

    public function test_a_stolen_or_expired_code_is_refused(): void
    {
        $user = $this->userWith(self::ALL);
        $tokens = app(MobileTokenService::class);
        $code = $tokens->issueCode($user, $this->challenge('right-verifier'), 'Phone');
        $this->assertNull($tokens->exchange($code, 'wrong-verifier'));
        $this->assertNull($tokens->exchange($code, 'right-verifier')); // The failed attempt used it up.

        $code = $tokens->issueCode($user, $this->challenge('right-verifier'), 'Phone');
        $this->travel(61)->seconds();
        $this->assertNull($tokens->exchange($code, 'right-verifier'));

        $code = $tokens->issueCode($user, $this->challenge('right-verifier'), 'Phone');
        $user->update(['status' => 'disabled']);
        $this->assertNull($tokens->exchange($code, 'right-verifier'));
        $this->get('/mobile/connect?challenge=short&state=x&device=y')->assertRedirect(); // Invalid request, no code.
    }

    public function test_tokens_expire_and_stop_with_the_account(): void
    {
        $user = $this->userWith(self::ALL);
        $token = $this->token($user);
        $this->travel(29)->days();
        $this->api($token, 'GET', '/me')->assertOk();
        $this->travel(29)->days();
        $this->api($token, 'GET', '/me')->assertOk(); // Use extends it.
        $this->travel(31)->days();
        $this->api($token, 'GET', '/me')->assertUnauthorized();
        $this->assertSame(0, MobileAccessToken::query()->count());

        $token = $this->token($user);
        foreach ([25, 25, 25] as $days) {
            $this->travel($days)->days();
            $this->api($token, 'GET', '/me')->assertOk();
        }
        $this->travel(16)->days(); // Day 91: the maximum, however often it was used.
        $this->api($token, 'GET', '/me')->assertUnauthorized();

        $token = $this->token($user);
        $user->update(['status' => 'disabled']);
        $this->api($token, 'GET', '/me')->assertUnauthorized();
    }

    // --- access on every endpoint ----------------------------------------------

    public function test_every_endpoint_requires_a_token_an_enabled_module_and_its_permission(): void
    {
        [$owner, $po, $bill, $items] = $this->scenario();
        $line = $this->saved($owner, $bill, $items['Door'], ['count' => '1']);
        $new = (string) Str::uuid();
        $endpoints = [
            // [method, path, body, permission that must be missing to be refused]
            ['GET', '/bills', [], 'invoices.view'],
            ['GET', '/purchase-orders', [], 'invoices.create'],
            ['POST', '/bills', ['purchase_order_id' => $po->id, 'creation_token' => $new], 'invoices.create'],
            ['GET', "/bills/{$bill->id}", [], 'invoices.view'],
            ['PUT', "/bills/{$bill->id}/measurements/$new", ['item_id' => $items['Door']->id, 'base_revision' => null, 'count' => '1'], 'invoices.edit'],
            ['DELETE', "/bills/{$bill->id}/measurements/{$line->uuid}", ['base_revision' => $line->revision], 'invoices.edit'],
            ['GET', "/bills/{$bill->id}/sheets/Abstract", [], 'invoices.view'],
            ['GET', "/bills/{$bill->id}/download/pdf", [], 'invoices.download'],
            ['GET', "/bills/{$bill->id}/download/xlsx", [], 'invoices.download'],
            ['POST', "/bills/{$bill->id}/submit", ['lock_version' => $bill->refresh()->lock_version], 'invoices.submit'],
        ];
        // No registered mobile route may be missing from the list above (sign-in and /me have their own tests).
        $this->assertCount(count($endpoints) - 1 + 3, collect(app('router')->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'api/mobile/v1')));

        $stranger = $this->token($this->userWith(array_diff(self::ALL, ['quotations.view_all'])));
        $all = $this->token($this->userWith(self::ALL));
        foreach ($endpoints as [$method, $path, $body, $permission]) {
            $this->api(null, $method, $path, $body)->assertUnauthorized();
            $this->api('wrong', $method, $path, $body)->assertUnauthorized();
            $this->api($this->token($this->userWith(array_diff(self::ALL, [$permission]))), $method, $path, $body)->assertForbidden();
            if (str_contains($path, '/bills/') || $method === 'POST') $this->api($stranger, $method, $path, $body)->assertForbidden();
        }
        $this->api(null, 'GET', '/bills/999999')->assertUnauthorized(); // Existence is not revealed.
        $this->actingAs($owner)->getJson(self::BASE.'/bills')->assertUnauthorized(); // Website cookies do not work here.
        $this->assertSame([1, 1, 'draft'], [RaBill::query()->count(), RaMeasurement::query()->count(), $bill->refresh()->status]);

        app(ModuleConfigurationService::class);
        \App\Models\ApplicationModule::query()->updateOrCreate(['module_key' => 'invoices'], ['label' => 'Invoices', 'is_enabled' => false]);
        foreach ($endpoints as [$method, $path, $body]) $this->api($all, $method, $path, $body)->assertNotFound();
    }

    public function test_lists_show_only_records_in_scope(): void
    {
        [$owner, $po, $bill] = $this->scenario();
        $this->api($this->token($owner), 'GET', '/bills?q=synthetic')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.ra_number', $bill->ra_number);
        $this->api($this->token($owner), 'GET', '/bills?q=nothing')->assertJsonPath('total', 0);
        $this->api($this->token($owner), 'GET', '/purchase-orders?q=po-1')->assertJsonPath('data.0.id', $po->id)->assertJsonPath('data.0.item_count', 5);
        $other = $this->token($this->userWith(['quotations.view_own', 'invoices.view', 'invoices.create']));
        $this->api($other, 'GET', '/bills')->assertJsonPath('total', 0);
        $this->api($other, 'GET', '/purchase-orders')->assertJsonPath('total', 0);
        $po->update(['status' => 'submitted']);
        $this->api($this->token($owner), 'GET', '/purchase-orders')->assertJsonPath('total', 0);
    }

    // --- workflow ---------------------------------------------------------------

    public function test_a_bill_is_drafted_once_measured_and_submitted_with_the_website_figures(): void
    {
        [$user, $po, $bill, $items] = $this->scenario();
        $token = $this->token($user);
        $form = ['purchase_order_id' => $po->id, 'creation_token' => (string) Str::uuid()];
        $second = $this->api($token, 'POST', '/bills', $form)->assertCreated()->json('id');
        $this->assertSame($second, $this->api($token, 'POST', '/bills', $form)->assertOk()->json('id'));
        $this->assertSame(2, RaBill::query()->count());

        $uuid = (string) Str::uuid();
        $area = $items['Partition']; // 100 SQM @ 50
        $response = $this->put_($token, $bill, $uuid, $area, ['location' => ' Lobby ', 'count' => '2', 'length' => '15', 'height' => '4'])->assertOk();
        $item = collect($response->json('items'))->firstWhere('id', $area->id);
        $this->assertSame(['120 SQM', '100 SQM', '100 SQM', '₹5,000.00', '20 SQM', true], [$item['measured'], $item['limit'], $item['claim'], $item['amount'], $item['pending'], $item['over_limit']]);
        $this->assertSame(['uuid' => $uuid, 'revision' => 1, 'location' => 'Lobby', 'count' => '2', 'length' => '15', 'width' => '', 'height' => '4', 'basis' => 'auto', 'quantity' => '120 SQM'], $item['lines'][0]);
        $this->assertSame(['₹5,000.00', '₹900.00', '₹5,900.00', '₹1,000.00', true], [$response->json('claim'), $response->json('tax'), $response->json('total'), $response->json('excess'), $response->json('has_excess')]);
        $this->assertSame('5900.00', $bill->refresh()->total);

        $sheets = $response->json('sheets');
        $this->assertCount(5, $sheets);
        foreach ($sheets as $sheet) $this->api($token, 'GET', "/bills/{$bill->id}/sheets/".rawurlencode($sheet))->assertOk()->assertJsonStructure(['name', 'widths', 'merges', 'rows']);
        $this->api($token, 'GET', "/bills/{$bill->id}/sheets/Nope")->assertNotFound();
        $this->assertStringStartsWith('%PDF', $this->api($token, 'GET', "/bills/{$bill->id}/download/pdf")->assertOk()->getContent());
        $this->assertStringStartsWith('PK', $this->api($token, 'GET', "/bills/{$bill->id}/download/xlsx")->assertOk()->streamedContent());

        $this->api($token, 'POST', "/bills/$second/submit", ['lock_version' => RaBill::query()->find($second)->lock_version])->assertUnprocessable(); // RA1 first.
        $this->api($token, 'POST', "/bills/{$bill->id}/submit", ['lock_version' => 1])->assertUnprocessable(); // Stale.
        $this->api($token, 'POST', "/bills/{$bill->id}/submit", ['lock_version' => $response->json('lock_version'), 'remark' => 'Done'])->assertOk()
            ->assertJsonPath('status', 'submitted')->assertJsonPath('can.edit', false)->assertJsonPath('history.1.remark', 'Done');
        $this->put_($token, $bill, (string) Str::uuid(), $area, ['count' => '1'])->assertUnprocessable();
        $this->assertSame('5900.00', $bill->refresh()->total);

        // The next bill shows the earlier lines and claim.
        $next = collect($this->api($token, 'GET', "/bills/$second")->json('items'))->firstWhere('id', $area->id);
        $this->assertSame([1, '100 SQM', $uuid], [$next['earlier'][0]['sequence'], $next['earlier'][0]['claim'], $next['earlier'][0]['lines'][0]['uuid']]);
    }

    public function test_repeated_and_conflicting_measurement_sends_are_safe(): void
    {
        [$user, , $bill, $items] = $this->scenario();
        $token = $this->token($user);
        $uuid = (string) Str::uuid();
        $door = $items['Door'];
        $this->put_($token, $bill, $uuid, $door, ['count' => '2'])->assertOk();
        $this->put_($token, $bill, $uuid, $door, ['count' => '2'])->assertOk(); // Same send again.
        $this->assertSame([1, 1], [RaMeasurement::query()->count(), (int) RaMeasurement::query()->value('revision')]);

        // The website changes the line; the phone still has revision 1.
        app(RaBillingService::class)->updateMeasurement($user, $bill, RaMeasurement::query()->value('id'), 'count', '4');
        $this->put_($token, $bill, $uuid, $door, ['count' => '3'], 1)->assertStatus(409)->assertJsonPath('current.count', '4')->assertJsonPath('current.revision', 2);
        $this->api($token, 'DELETE', "/bills/{$bill->id}/measurements/$uuid", ['base_revision' => 1])->assertStatus(409);
        $this->put_($token, $bill, $uuid, $door, ['count' => '3'], 2)->assertOk();
        $this->assertSame('3.0000', RaMeasurement::query()->value('count'));

        $this->put_($token, $bill, $uuid, $items['Film'], ['count' => '3'], 3)->assertUnprocessable(); // A line cannot move to another item.
        $this->api($token, 'DELETE', "/bills/{$bill->id}/measurements/$uuid", ['base_revision' => 3])->assertOk();
        $this->api($token, 'DELETE', "/bills/{$bill->id}/measurements/$uuid", ['base_revision' => 3])->assertOk(); // Already gone.
        $this->put_($token, $bill, $uuid, $door, ['count' => '9'], 3)->assertStatus(409)->assertJsonPath('current', null);
        $this->assertSame(0, RaMeasurement::query()->count());
    }

    public function test_measurement_values_are_validated_and_match_the_website(): void
    {
        [$user, $po, $bill, $items] = $this->scenario();
        $token = $this->token($user);
        foreach ([['count' => 'abc'], ['count' => '1', 'length' => '-1'], ['count' => '1.23456'], ['basis' => 'depth'], ['location' => str_repeat('x', 241)]] as $bad) {
            $this->put_($token, $bill, (string) Str::uuid(), $items['Partition'], $bad)->assertUnprocessable();
        }
        $this->put_($token, $bill, 'not-a-uuid', $items['Door'], ['count' => '1'])->assertNotFound();
        $foreign = RaBillingItem::query()->create(['purchase_order_id' => tap($po->replicate()->forceFill(['po_number' => 'PO-9', 'normalized_po_number' => 'PO-9']))->save()->id, 'display_order' => 1, 'item_no' => '1.1', 'title' => 'X', 'uom' => 'NOS', 'mode' => 'count']);
        $this->put_($token, $bill, (string) Str::uuid(), $foreign, ['count' => '1'])->assertNotFound();

        // The same entry typed on the website and sent from a phone stores the same values.
        $values = ['count' => '-1.5', 'length' => '3.125', 'width' => '0.0005', 'height' => '2'];
        $web = $this->saved($user, $bill, $items['Partition'], $values);
        $this->put_($token, $bill, $uuid = (string) Str::uuid(), $items['Partition'], $values)->assertOk();
        $fields = ['count', 'length_mm', 'width_mm', 'height_mm', 'basis'];
        $this->assertSame($web->only($fields), RaMeasurement::query()->where('uuid', $uuid)->sole()->only($fields));
    }

    public function test_an_editor_without_edit_all_cannot_change_a_colleagues_draft(): void
    {
        [, , $bill, $items] = $this->scenario();
        $this->put_($this->token($this->userWith(self::ALL)), $bill, (string) Str::uuid(), $items['Door'], ['count' => '1'])->assertForbidden();
        $this->put_($this->token($this->userWith([...self::ALL, 'invoices.edit_all'])), $bill, (string) Str::uuid(), $items['Door'], ['count' => '1'])->assertOk();
    }

    // --- iPhone web app -----------------------------------------------------------

    public function test_the_iphone_app_uses_the_website_session(): void
    {
        [$user, , $bill] = $this->scenario();
        $this->getJson('/invoices/app/api/bills')->assertUnauthorized();
        $this->actingAs($this->userWith(['quotations.view_all']))->getJson('/invoices/app/api/bills')->assertForbidden();
        $this->actingAs($user)->getJson("/invoices/app/api/bills/{$bill->id}")->assertOk()->assertJsonPath('ra_number', $bill->ra_number);
        foreach (collect(app('router')->getRoutes())->filter(fn ($route) => str_starts_with($route->uri(), 'invoices/app/api')) as $route) {
            $required = str_ends_with($route->uri(), 'sign-out') ? ['web', 'auth'] : ['web', 'auth', 'mobile.access'];
            $this->assertSame([], array_diff($required, $route->gatherMiddleware()), $route->uri());
        }
        $user->update(['status' => 'disabled']);
        $this->actingAs($user->refresh())->getJson('/invoices/app/api/bills')->assertUnauthorized();
    }

    public function test_the_iphone_app_installs_and_signs_in_and_out(): void
    {
        $this->get('/invoices/app')->assertOk()->assertSee('apple-touch-icon', false)->assertSee('viewport-fit=cover', false);
        $this->get('/invoices/app/manifest.webmanifest')->assertOk()->assertJsonPath('display', 'standalone')->assertJsonPath('start_url', '/invoices/app');
        $worker = $this->get('/invoices/app/sw.js')->assertOk();
        $this->assertStringStartsWith('text/javascript', $worker->headers->get('Content-Type'));
        $this->assertSame('/invoices/app', $worker->headers->get('Service-Worker-Allowed')); // Without it browsers refuse the scope.
        $this->get('/invoices/app/sign-in')->assertRedirect(route('auth.microsoft.redirect'))->assertSessionHas('url.intended', route('invoices.app.shell'));
        $this->get('/invoices/app')->assertDontSee('Administrator');

        $user = $this->userWith(self::ALL);
        $this->actingAs($user)->get('/invoices/app')->assertDontSee($user->name); // The page is stored on the phone.
        $this->postJson('/invoices/app/api/sign-out')->assertOk();
        $this->assertGuest();
    }

    // --- helpers --------------------------------------------------------------------

    private function api(?string $token, string $method, string $path, array $body = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->json($method, self::BASE.$path, $body, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    private function put_(string $token, RaBill $bill, string $uuid, RaBillingItem $item, array $values, ?int $revision = null): TestResponse
    {
        return $this->api($token, 'PUT', "/bills/{$bill->id}/measurements/$uuid", $values + ['item_id' => $item->id, 'base_revision' => $revision]);
    }

    private function token(User $user): string
    {
        $tokens = app(MobileTokenService::class);
        $verifier = Str::random(64);

        return $tokens->exchange($tokens->issueCode($user, $this->challenge($verifier), 'Synthetic Phone'), $verifier)['token'];
    }

    private function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    private function saved(User $user, RaBill $bill, RaBillingItem $item, array $values): RaMeasurement
    {
        $billing = app(RaBillingService::class);
        $line = $billing->addMeasurement($user, $bill, $item->id);
        foreach ($values as $field => $value) $billing->updateMeasurement($user, $bill, $line->id, $field, $value);

        return $line->refresh();
    }

    /** @return array{0: User, 1: PurchaseOrder, 2: RaBill, 3: \Illuminate\Support\Collection<string, RaBillingItem>} */
    private function scenario(): array
    {
        $user = $this->userWith(self::ALL);
        $client = Client::query()->create(['company_name' => 'Synthetic Client', 'is_active' => true]);
        $family = QuotationFamily::query()->create(['quotation_number' => 'Q-'.uniqid(), 'client_id' => $client->id, 'created_by' => $user->id]);
        $revision = QuotationRevision::query()->create([
            'quotation_family_id' => $family->id, 'revision_number' => 1, 'client_id' => $client->id, 'project_name' => 'Synthetic Fit-out',
            'location' => 'Site', 'review_status' => 'approved', 'commercial_status' => 'Submitted', 'prepared_by' => $user->id,
            'subtotal' => '0', 'tax_amount' => '0', 'grand_total' => '0',
        ]);
        $line = fn (string $title, string $unit, string $quantity, string $rate): array => ['item_code' => 'S-'.$title, 'title' => $title, 'description' => 'Synthetic '.$title, 'unit' => $unit, 'quantity' => $quantity, 'selling_rate' => $rate];
        $po = PurchaseOrder::query()->create([
            'client_id' => $client->id, 'quotation_revision_id' => $revision->id, 'po_number' => 'PO-1', 'normalized_po_number' => 'PO-1',
            'received_date' => '2026-12-01', 'recorded_by' => $user->id, 'status' => 'approved', 'gst_percentage' => '18.00',
            'commercial_snapshot' => ['quotation_number' => 'Q-1', 'project_name' => 'Synthetic Fit-out', 'location' => 'Site', 'lines' => [
                $line('Partition', 'Square metre', '100', '50'), $line('Film', 'Square foot', '500', '27.88'), $line('Skirting', 'RFT', '200', '12.345'),
                $line('Door', 'Number', '5', '800'), $line('Concrete', 'Cubic metre', '3', '999.99'),
            ]],
        ]);
        $bill = app(RaBillService::class)->createDraftFromPurchaseOrder($user, $po);

        return [$user, $po, $bill, RaBillingItem::query()->get()->keyBy('title')];
    }

    private function userWith(array $keys): User
    {
        $suffix = uniqid();
        $role = Role::query()->create(['name' => 'Test '.$suffix, 'slug' => 'test-'.$suffix, 'is_super_admin' => false]);
        $role->permissions()->attach(Permission::query()->whereIn('key', $keys)->pluck('id'));
        $user = User::factory()->create(['status' => 'active', 'entra_tenant_id' => '11111111-1111-4111-8111-111111111111', 'entra_object_id' => fake()->uuid()]);
        $user->roles()->attach($role->id);

        return $user;
    }
}
