<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\I18n;

use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Infrastructure\I18n\Translator;
use OpenWealth\Tests\Framework\TestCase;

/**
 * Minimal Translator created under M2 Task 1 controller ruling 1; Task 2
 * extends this API and these dictionaries rather than duplicating them.
 */
final class TranslatorTest extends TestCase
{
    public function testTranslatesFromExternalDictionariesInBothLocales(): void
    {
        $dir = dirname(__DIR__, 4) . '/translations';

        $de = new Translator('de-DE', $dir);
        $this->assertSame('de-DE', $de->locale());
        $this->assertSame('Seite nicht gefunden', $de->trans('error.404.title'));
        $this->assertSame('Ein Fehler ist aufgetreten', $de->trans('error.500.title'));

        $en = new Translator('en-GB', $dir);
        $this->assertSame('en-GB', $en->locale());
        $this->assertSame('Page not found', $en->trans('error.404.title'));
        $this->assertSame('An error occurred', $en->trans('error.500.title'));

        // Both locales carry the same key set for the Task 1 strings.
        foreach (['error.404.title', 'error.404.message', 'error.500.title', 'error.500.message', 'error.generic.title', 'error.generic.message', 'route.home.title', 'route.home.heading', 'route.logout.confirmation'] as $key) {
            $this->assertTrue($de->trans($key) !== '', "de missing {$key}");
            $this->assertTrue($en->trans($key) !== '', "en missing {$key}");
        }
    }

    /**
     * Fix round 1 (Important 8): every client-facing technical error code must
     * have an equivalent, non-empty external dictionary entry in BOTH locales,
     * so the localized-message rendering never falls back to code-only output
     * in practice. The codes themselves remain stable machine identifiers.
     */
    public function testEveryClientFacingErrorCodeHasEquivalentDeAndEnEntries(): void
    {
        $dir = dirname(__DIR__, 4) . '/translations';
        $de = new Translator('de-DE', $dir);
        $en = new Translator('en-GB', $dir);

        $codes = [
            'csrf.token_missing',
            'csrf.token_invalid',
            'http.body_too_large',
            'http.json_depth_exceeded',
            'http.invalid_json',
            'http.not_found',
            'http.method_not_allowed',
            'workload.invalid_calculation',
            'workload.too_many_scenarios',
            'workload.term_out_of_range',
            'workload.rate_out_of_range',
            'workload.amount_out_of_range',
            'workload.invalid_date',
            'workload.too_many_items',
            'workload.work_exceeded',
            'workload.rate_exceeded',
            'workload.capacity_exceeded',
            'workload.unclassified_route',
            'session.cleanup_saturated',
            // Slice 3A: fixed controller-phase working-state error codes.
            'working_state.invalid_snapshot',
            'working_state.non_canonical_snapshot',
            'working_state.snapshot_too_large',
            'working_state.revision_overflow',
            'working_state.invalid_revision',
            'working_state.invalid_client_sequence',
            'working_state.invalid_state',
            'working_state.method_not_allowed',
            'working_state.admission_required',
            'working_state.invalid_mode',
            'working_state.invalid_locale',
            'working_state.revision_conflict',
            'working_state.session_closed',
            'working_state.close_failed',
            'working_state.close_warning',
        ];
        foreach ($codes as $code) {
            $deText = $de->trans($code);
            $enText = $en->trans($code);
            $this->assertTrue($deText !== '', "de dictionary must carry {$code}");
            $this->assertTrue($enText !== '', "en dictionary must carry {$code}");
            $this->assertTrue($deText !== $enText, "de/en texts for {$code} must be equivalent translations, not the same string");
        }
    }

    public function testLogoutFailureMessageExistsInBothLocales(): void
    {
        $dir = dirname(__DIR__, 4) . '/translations';
        $de = require $dir . '/de/messages.php';
        $en = require $dir . '/en/messages.php';

        $this->assertTrue(isset($de['session.logout_failed']) && is_string($de['session.logout_failed']) && $de['session.logout_failed'] !== '');
        $this->assertTrue(isset($en['session.logout_failed']) && is_string($en['session.logout_failed']) && $en['session.logout_failed'] !== '');
        $this->assertTrue($de['session.logout_failed'] !== $en['session.logout_failed']);
    }

    public function testMissingKeyFailsLoudly(): void
    {
        $translator = new Translator('de-DE', dirname(__DIR__, 4) . '/translations');
        $this->assertThrows(
            static fn() => $translator->trans('no.such.key'),
            \RuntimeException::class,
            'missing keys must fail loudly instead of rendering raw key names'
        );
    }

    public function testUnsupportedLocaleOrMissingDictionaryFailsLoudly(): void
    {
        $dir = dirname(__DIR__, 4) . '/translations';
        $this->assertThrows(
            static fn() => new Translator('fr-FR', $dir),
            \RuntimeException::class,
            'a locale without a dictionary must fail loudly'
        );
        $this->assertThrows(
            static fn() => new Translator('de-DE', '/nonexistent-dir'),
            \RuntimeException::class
        );
        $this->assertThrows(
            static fn() => new Translator('not a locale', $dir),
            \InvalidArgumentException::class
        );
    }

    public function testNegotiatorBackedTranslatorFollowsEachRequestWithoutSessionScope(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');
        $translator = new Translator($negotiator, dirname(__DIR__, 4) . '/translations');

        $this->assertSame($negotiator, $translator->localeNegotiator());
        $negotiator->beginRequest('en-GB');
        $this->assertSame('en-GB', $translator->locale());
        $this->assertSame('Welcome to OpenWealth', $translator->trans('route.home.heading'));

        $negotiator->beginRequest('de-DE');
        $this->assertSame('de-DE', $translator->locale());
        $this->assertSame('Willkommen bei OpenWealth', $translator->trans('route.home.heading'));
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'translation reads must not require or start a session');
    }

    public function testDictionariesHaveExactParityAndEveryTask2ConsumerKey(): void
    {
        $dir = dirname(__DIR__, 4) . '/translations';
        $de = require $dir . '/de/messages.php';
        $en = require $dir . '/en/messages.php';
        $deKeys = array_keys($de);
        $enKeys = array_keys($en);
        sort($deKeys);
        sort($enKeys);

        $this->assertSame($deKeys, $enKeys, 'de/en dictionaries must have exactly the same keys');
        foreach ($deKeys as $key) {
            $this->assertTrue(isset($de[$key]) && is_string($de[$key]) && $de[$key] !== '', "de value must be non-empty: {$key}");
            $this->assertTrue(isset($en[$key]) && is_string($en[$key]) && $en[$key] !== '', "en value must be non-empty: {$key}");
        }
        foreach (['navigation.language', 'navigation.language_switch', 'locale.de-DE', 'locale.en-GB', 'validation.locale_invalid'] as $key) {
            $this->assertTrue(isset($de[$key]) && is_string($de[$key]) && $de[$key] !== '', "missing de Task 2 consumer key: {$key}");
            $this->assertTrue(isset($en[$key]) && is_string($en[$key]) && $en[$key] !== '', "missing en Task 2 consumer key: {$key}");
        }
    }
}
