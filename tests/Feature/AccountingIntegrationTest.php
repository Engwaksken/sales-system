<?php

namespace Tests\Feature;

use App\Models\AccountingIntegration;
use App\Models\AccountingJournal;
use App\Models\AccountingSyncLog;
use App\Models\Branch;
use App\Models\RolePermission;
use App\Models\User;
use App\Services\AccountingSync\AccountingSyncService;
use App\Services\AccountingSync\Connectors\TallyConnector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        $branch = Branch::query()->first() ?? Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);

        return User::create([
            'name' => 'Test '.$role, 'email' => Str::lower(Str::random(8)).'@example.com',
            'password' => Hash::make('Secret123'), 'role' => $role, 'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);
    }

    private function journal(?string $date = null, float $amount = 1180): AccountingJournal
    {
        $journal = AccountingJournal::create([
            'journal_no' => 'SJ-'.Str::random(6), 'journal_type' => 'SJ', 'reference_no' => 'INV-001',
            'reference_type' => 'sale', 'reference_id' => 999, 'journal_date' => $date ?? now()->toDateString(),
            'description' => 'Sale #999', 'branch_id' => null, 'created_by' => null, 'is_posted' => true,
        ]);
        $journal->journal_entries()->create(['account_code' => '1100', 'description' => 'Receivable', 'debit' => $amount, 'credit' => 0]);
        $journal->journal_entries()->create(['account_code' => '2100', 'description' => 'VAT', 'debit' => 0, 'credit' => 180]);
        $journal->journal_entries()->create(['account_code' => '4000', 'description' => 'Revenue', 'debit' => 0, 'credit' => $amount - 180]);

        return $journal;
    }

    private function quickBooks(?array $map = null): AccountingIntegration
    {
        return AccountingIntegration::create([
            'provider' => 'quickbooks', 'is_enabled' => true, 'auto_sync' => false, 'environment' => 'sandbox',
            'client_id' => 'cid', 'client_secret' => 'csecret', 'access_token' => 'token', 'refresh_token' => 'refresh',
            'token_expires_at' => now()->addHour(), 'company_id' => '9130', 'company_name' => 'Test Co',
            'account_map' => $map ?? [
                '1100' => ['id' => '84', 'name' => 'Accounts Receivable', 'type' => 'Accounts Receivable'],
                '2100' => ['id' => '90', 'name' => 'VAT Payable', 'type' => 'Other Current Liability'],
                '4000' => ['id' => '79', 'name' => 'Sales', 'type' => 'Income'],
            ],
        ]);
    }

    public function test_only_the_super_admin_can_open_accounting_software_settings(): void
    {
        $manager = $this->user('manager');
        RolePermission::create(['role' => 'manager', 'permission_key' => 'manage_settings']);

        $this->actingAs($manager)->get(route('accounting-integrations.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('settings.index'))->assertOk()->assertDontSee('Accounting software');

        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('accounting-integrations.index'))->assertOk()
            ->assertSee('QuickBooks Online')->assertSee('Zoho Books')->assertSee('Sage Accounting')->assertSee('Tally');
        $this->actingAs($admin)->get(route('settings.index'))->assertOk()
            ->assertSee('Accounting software')->assertSee(route('accounting-integrations.edit', 'zoho'), false);
        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'sage'))->assertOk()
            ->assertSee(route('accounting-integrations.callback', 'sage'), false);
        $this->actingAs($admin)->get('/settings/accounting-software/xero')->assertNotFound();
    }

    public function test_client_secret_is_encrypted_and_never_shown(): void
    {
        $admin = $this->user();

        $this->actingAs($admin)->put(route('accounting-integrations.update', 'quickbooks'), [
            'client_id' => 'ABC123', 'client_secret' => 'top-secret-value', 'environment' => 'sandbox', 'is_enabled' => '1',
        ])->assertRedirect(route('accounting-integrations.edit', 'quickbooks'));

        $integration = AccountingIntegration::where('provider', 'quickbooks')->first();
        $this->assertSame('top-secret-value', $integration->client_secret);
        $this->assertStringNotContainsString('top-secret-value', (string) \DB::table('accounting_integrations')->value('client_secret'));

        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'quickbooks'))
            ->assertOk()->assertDontSee('top-secret-value')->assertSee('Saved. Leave blank to keep it.');

        // A blank secret keeps the saved one.
        $this->actingAs($admin)->put(route('accounting-integrations.update', 'quickbooks'), [
            'client_id' => 'ABC123', 'client_secret' => '', 'environment' => 'sandbox',
        ]);
        $this->assertSame('top-secret-value', $integration->fresh()->client_secret);
    }

    public function test_quickbooks_sign_in_checks_state_and_stores_tokens(): void
    {
        $admin = $this->user();
        AccountingIntegration::create(['provider' => 'quickbooks', 'client_id' => 'cid', 'client_secret' => 'csecret', 'environment' => 'sandbox']);

        $response = $this->actingAs($admin)->post(route('accounting-integrations.connect', 'quickbooks'));
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://appcenter.intuit.com/connect/oauth2?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(route('accounting-integrations.callback', 'quickbooks'), $query['redirect_uri']);

        Http::fake([
            'oauth.platform.intuit.com/*' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600]),
            'sandbox-quickbooks.api.intuit.com/v3/company/4620/companyinfo/*' => Http::response(['CompanyInfo' => ['CompanyName' => 'Kemmy Books']]),
            'sandbox-quickbooks.api.intuit.com/v3/company/4620/query*' => Http::response(['QueryResponse' => ['Account' => [
                ['Id' => '84', 'Name' => 'Accounts Receivable (A/R)', 'AccountType' => 'Accounts Receivable'],
            ]]]),
        ]);

        // A forged state is refused and nothing is exchanged.
        $this->actingAs($admin)->withSession(['accounting_oauth' => ['provider' => 'quickbooks', 'state' => $query['state']]])
            ->get(route('accounting-integrations.callback', ['quickbooks', 'state' => 'wrong', 'code' => 'c', 'realmId' => '1']))
            ->assertSessionHasErrors('connect');
        Http::assertNothingSent();

        $this->actingAs($admin)->withSession(['accounting_oauth' => ['provider' => 'quickbooks', 'state' => $query['state']]])
            ->get(route('accounting-integrations.callback', ['quickbooks', 'state' => $query['state'], 'code' => 'the-code', 'realmId' => '4620']))
            ->assertRedirect(route('accounting-integrations.edit', 'quickbooks'))
            ->assertSessionHasNoErrors();

        $integration = AccountingIntegration::where('provider', 'quickbooks')->first();
        $this->assertTrue($integration->isConnected());
        $this->assertSame('rt', $integration->refresh_token);
        $this->assertSame('4620', $integration->company_id);
        $this->assertSame('Kemmy Books', $integration->company_name);
        $this->assertSame(now()->toDateString(), $integration->sync_from->toDateString());
        $this->assertCount(1, $integration->remote_accounts);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'oauth.platform.intuit.com')
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('cid:csecret'))
            && $r['code'] === 'the-code');
    }

    public function test_a_journal_is_sent_to_quickbooks_once_with_the_customer_on_receivables(): void
    {
        $integration = $this->quickBooks();
        $journal = $this->journal();

        Http::fake([
            '*/query*' => Http::response(['QueryResponse' => []]),
            '*/customer*' => Http::response(['Customer' => ['Id' => '58']]),
            '*/journalentry*' => Http::response(['JournalEntry' => ['Id' => '1001']]),
        ]);

        $sync = app(AccountingSyncService::class);
        $this->assertSame([1, 0], $sync->sync($integration));
        $this->assertSame([0, 0], $sync->sync($integration->fresh()));
        $sync->push($integration->fresh(), $journal); // Already sent: must not post again.

        $log = AccountingSyncLog::where('journal_id', $journal->id)->sole();
        $this->assertSame('synced', $log->status);
        $this->assertSame('1001', $log->external_id);

        $posted = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn ($r) => str_contains($r->url(), '/journalentry'));
        $this->assertCount(1, $posted);
        $body = $posted->first()->data();
        $this->assertSame(now()->toDateString(), $body['TxnDate']);
        $this->assertSame('Debit', $body['Line'][0]['JournalEntryLineDetail']['PostingType']);
        $this->assertSame('84', $body['Line'][0]['JournalEntryLineDetail']['AccountRef']['value']);
        $this->assertSame('58', $body['Line'][0]['JournalEntryLineDetail']['Entity']['EntityRef']['value']);
        $this->assertArrayNotHasKey('Entity', $body['Line'][2]['JournalEntryLineDetail']);
        $this->assertEquals(1180.0, $body['Line'][0]['Amount']);
        $this->assertStringContainsString('minorversion=', $posted->first()->url());
    }

    public function test_unmatched_accounts_fail_with_a_clear_message_and_are_retried(): void
    {
        $integration = $this->quickBooks(['4000' => ['id' => '79', 'name' => 'Sales', 'type' => 'Income']]);
        $this->journal();
        Http::fake();

        $this->assertSame([0, 1], app(AccountingSyncService::class)->sync($integration));
        $log = AccountingSyncLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('1100', $log->message);
        $this->assertStringContainsString('2100', $log->message);
        Http::assertNothingSent();

        // Still waiting, so the next run tries it again.
        $this->assertCount(1, app(AccountingSyncService::class)->pendingJournals($integration->fresh()));
    }

    public function test_journals_before_the_start_date_are_not_sent(): void
    {
        $integration = $this->quickBooks();
        $integration->update(['sync_from' => now()->toDateString()]);
        $this->journal(now()->subDays(3)->toDateString());

        $this->assertCount(0, app(AccountingSyncService::class)->pendingJournals($integration));
    }

    public function test_deleting_a_sent_journal_sends_a_reversal(): void
    {
        $integration = $this->quickBooks();
        $journal = $this->journal();
        Http::fake([
            '*/query*' => Http::response(['QueryResponse' => ['Customer' => [['Id' => '58']]]]),
            '*/journalentry*' => Http::sequence()->push(['JournalEntry' => ['Id' => '1001']])->push(['JournalEntry' => ['Id' => '1002']]),
        ]);
        $sync = app(AccountingSyncService::class);
        $sync->sync($integration);

        $journal->journal_entries()->delete();
        $journal->delete();

        $reversal = AccountingSyncLog::where('action', 'reverse')->sole();
        $this->assertSame('pending', $reversal->status);

        $this->assertSame([1, 0], $sync->sync($integration->fresh()));
        $this->assertSame('1002', $reversal->fresh()->external_id);

        $body = collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn ($r) => str_contains($r->url(), '/journalentry'))->last()->data();
        $this->assertSame('Credit', $body['Line'][0]['JournalEntryLineDetail']['PostingType']);
        $this->assertSame('84', $body['Line'][0]['JournalEntryLineDetail']['AccountRef']['value']);
        $this->assertStringStartsWith('R-', $body['DocNumber']);
    }

    public function test_tally_voucher_xml_and_file_download(): void
    {
        $xml = TallyConnector::envelope([[
            'number' => 'SJ-1', 'date' => '2026-12-21', 'reference' => 'INV-1', 'memo' => 'Sale & more', 'customer' => null,
            'lines' => [
                ['account_id' => 'Sundry Debtors', 'debit' => 1180, 'credit' => 0, 'description' => ''],
                ['account_id' => 'Sales', 'debit' => 0, 'credit' => 1180, 'description' => ''],
            ],
        ]], 'Kemmy Ltd');

        $this->assertStringContainsString('<SVCURRENTCOMPANY>Kemmy Ltd</SVCURRENTCOMPANY>', $xml);
        $this->assertStringContainsString('<DATE>20261221</DATE>', $xml);
        $this->assertStringContainsString('<LEDGERNAME>Sundry Debtors</LEDGERNAME><ISDEEMEDPOSITIVE>Yes</ISDEEMEDPOSITIVE><AMOUNT>-1180.00</AMOUNT>', $xml);
        $this->assertStringContainsString('<LEDGERNAME>Sales</LEDGERNAME><ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE><AMOUNT>1180.00</AMOUNT>', $xml);
        $this->assertStringContainsString('Sale &amp; more', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));

        $admin = $this->user();
        AccountingIntegration::create(['provider' => 'tally', 'account_map' => [
            '1100' => ['id' => 'Sundry Debtors', 'name' => 'Sundry Debtors', 'type' => ''],
            '2100' => ['id' => 'Output VAT', 'name' => 'Output VAT', 'type' => ''],
            '4000' => ['id' => 'Sales', 'name' => 'Sales', 'type' => ''],
        ]]);
        $this->journal();

        $response = $this->actingAs($admin)->get(route('accounting-integrations.tally-export'));
        $response->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertStringContainsString('<LEDGERNAME>Output VAT</LEDGERNAME>', $response->getContent());
        $this->assertSame('synced', AccountingSyncLog::sole()->status);

        // Already downloaded: nothing new the second time.
        $this->actingAs($admin)->get(route('accounting-integrations.tally-export'))->assertRedirect();
    }

    public function test_tally_direct_push_reads_the_tally_response(): void
    {
        $integration = AccountingIntegration::create(['provider' => 'tally', 'host' => 'http://tally.test:9000', 'is_enabled' => true, 'account_map' => [
            '1100' => ['id' => 'Debtors', 'name' => 'Debtors', 'type' => ''],
            '2100' => ['id' => 'VAT', 'name' => 'VAT', 'type' => ''],
            '4000' => ['id' => 'Sales', 'name' => 'Sales', 'type' => ''],
        ]]);
        $this->journal();

        Http::fake(['tally.test*' => Http::response('<RESPONSE><CREATED>1</CREATED><ALTERED>0</ALTERED><ERRORS>0</ERRORS><LASTVCHID>77</LASTVCHID></RESPONSE>')]);
        $this->assertSame([1, 0], app(AccountingSyncService::class)->sync($integration));
        $this->assertSame('77', AccountingSyncLog::sole()->external_id);
    }

    public function test_the_sync_command_runs_for_connected_integrations(): void
    {
        $this->quickBooks();
        $this->journal();
        Http::fake([
            '*/query*' => Http::response(['QueryResponse' => ['Customer' => [['Id' => '58']]]]),
            '*/journalentry*' => Http::response(['JournalEntry' => ['Id' => '1001']]),
        ]);

        $this->artisan('accounting:sync')->expectsOutputToContain('QuickBooks Online: 1 sent, 0 failed.')->assertSuccessful();
    }

    public function test_zoho_books_journal_and_error_codes(): void
    {
        $integration = AccountingIntegration::create([
            'provider' => 'zoho', 'is_enabled' => true, 'region' => 'eu', 'client_id' => 'c', 'client_secret' => 's',
            'access_token' => 't', 'refresh_token' => 'r', 'token_expires_at' => now()->addHour(), 'company_id' => '600',
            'account_map' => [
                '1100' => ['id' => 'ar1', 'name' => 'Accounts Receivable', 'type' => 'accounts_receivable'],
                '2100' => ['id' => 'vat1', 'name' => 'VAT', 'type' => 'other_current_liability'],
                '4000' => ['id' => 'inc1', 'name' => 'Sales', 'type' => 'income'],
            ],
        ]);
        $first = $this->journal();
        $this->journal();

        Http::fake([
            'www.zohoapis.eu/books/v3/contacts*' => Http::response(['code' => 0, 'contacts' => [['contact_id' => 'cust9']]]),
            'www.zohoapis.eu/books/v3/journals*' => Http::sequence()
                ->push(['code' => 0, 'journal' => ['journal_id' => 'j1']])
                ->push(['code' => 1001, 'message' => 'Journal date is in a locked period.']),
        ]);

        $this->assertSame([1, 1], app(AccountingSyncService::class)->sync($integration));
        $this->assertSame('j1', AccountingSyncLog::where('journal_id', $first->id)->value('external_id'));
        $this->assertStringContainsString('locked period', AccountingSyncLog::where('status', 'failed')->value('message'));

        $request = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => str_contains($r->url(), '/journals'));
        $this->assertStringContainsString('organization_id=600', $request->url());
        $this->assertTrue($request->hasHeader('Authorization', 'Zoho-oauthtoken t'));
        $this->assertSame('debit', $request['line_items'][0]['debit_or_credit']);
        $this->assertSame('cust9', $request['line_items'][0]['customer_id']);
        $this->assertArrayNotHasKey('customer_id', $request['line_items'][2]);
    }

    public function test_sage_refreshes_an_expired_token_before_sending(): void
    {
        $integration = AccountingIntegration::create([
            'provider' => 'sage', 'is_enabled' => true, 'client_id' => 'c', 'client_secret' => 's',
            'access_token' => 'old', 'refresh_token' => 'r1', 'token_expires_at' => now()->subMinute(), 'company_id' => 'biz1',
            'account_map' => [
                '1100' => ['id' => 'l1', 'name' => 'Clearing', 'type' => ''],
                '2100' => ['id' => 'l2', 'name' => 'VAT', 'type' => ''],
                '4000' => ['id' => 'l3', 'name' => 'Sales', 'type' => ''],
            ],
        ]);
        $this->journal();

        Http::fake([
            'oauth.accounting.sage.com/token' => Http::response(['access_token' => 'new', 'refresh_token' => 'r2', 'expires_in' => 300]),
            'api.accounting.sage.com/v3.1/journals' => Http::response(['id' => 'sage-j1'], 201),
        ]);

        $this->assertSame([1, 0], app(AccountingSyncService::class)->sync($integration));
        $this->assertSame('r2', $integration->fresh()->refresh_token);

        $request = collect(Http::recorded())->map(fn ($pair) => $pair[0])->first(fn ($r) => str_contains($r->url(), '/journals'));
        $this->assertTrue($request->hasHeader('Authorization', 'Bearer new'));
        $this->assertTrue($request->hasHeader('X-Business', 'biz1'));
        $this->assertSame('l1', $request['journal']['journal_lines'][0]['ledger_account_id']);
        $this->assertEquals(1180.0, $request['journal']['journal_lines'][0]['debit']);
    }

    public function test_every_setup_page_renders_once_connected(): void
    {
        $admin = $this->user();
        \App\Models\ChartOfAccount::create(['account_code' => '1100', 'account_name' => 'Accounts Receivable', 'account_type' => 'Asset', 'account_category' => 'Current Assets', 'normal_balance' => 'Debit']);
        $integration = $this->quickBooks();
        $integration->update(['remote_accounts' => [['id' => '84', 'name' => 'Debtors', 'code' => '', 'type' => 'Accounts Receivable']], 'last_error' => 'Something failed']);
        AccountingIntegration::create(['provider' => 'tally', 'host' => 'http://tally.test:9000']);
        AccountingIntegration::create(['provider' => 'zoho', 'client_id' => 'c', 'refresh_token' => 'r', 'company_id' => '1', 'company_name' => 'Zoho Org']);
        AccountingIntegration::create(['provider' => 'sage', 'client_id' => 'c']);
        $journal = $this->journal();
        AccountingSyncLog::create(['provider' => 'quickbooks', 'journal_id' => $journal->id, 'status' => 'failed', 'attempts' => 2, 'message' => 'Map these accounts']);
        AccountingSyncLog::create(['provider' => 'quickbooks', 'journal_id' => 12345, 'action' => 'reverse', 'status' => 'synced', 'external_id' => '9', 'payload' => ['number' => 'R-SJ-9']]);

        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'quickbooks'))->assertOk()
            ->assertSee('Test Co')->assertSee('Debtors')->assertSee('Map these accounts')->assertSee('R-SJ-9')->assertSee('Try failed ones again');
        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'tally'))->assertOk()->assertSee('Download for Tally')->assertSee('tally-ledgers', false);
        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'zoho'))->assertOk()->assertSee('Organization ID');
        $this->actingAs($admin)->get(route('accounting-integrations.edit', 'sage'))->assertOk()->assertSee('Connect');
        $this->actingAs($admin)->get(route('accounting-integrations.index'))->assertOk()->assertSee('1 failed');
    }
}
