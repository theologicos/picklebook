<?php

namespace Tests\Feature;

use App\Support\Business;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // Carbon's locale is global, so don't leak Filipino dates into other tests.
        Carbon::setLocale('en');

        parent::tearDown();
    }

    public function test_visitors_get_english_by_default(): void
    {
        $this->get('/')->assertOk();

        $this->assertSame('en', app()->getLocale());
    }

    public function test_the_owner_default_language_is_used(): void
    {
        app(Business::class)->save(['default_locale' => 'fil']);

        $this->get('/')->assertOk();

        $this->assertSame('fil', app()->getLocale());
    }

    public function test_a_visitor_can_switch_language(): void
    {
        $this->from('/')->post(route('locale.switch', 'fil'))->assertRedirect('/');

        $this->get('/');
        $this->assertSame('fil', app()->getLocale());
    }

    public function test_unknown_languages_are_rejected(): void
    {
        $this->post('/locale/xx')->assertNotFound();
    }
}
