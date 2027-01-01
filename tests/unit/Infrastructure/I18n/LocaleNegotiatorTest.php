<?php
declare(strict_types=1);

namespace OpenWealth\Tests\Unit\Infrastructure\I18n;

use OpenWealth\Infrastructure\I18n\LocaleNegotiator;
use OpenWealth\Tests\Framework\TestCase;

final class LocaleNegotiatorTest extends TestCase
{
    public function testExplicitSelectionOverridesPersistedHeaderAndDefault(): void
    {
        $negotiator = new LocaleNegotiator('en-GB');

        $this->assertSame('de-DE', $negotiator->negotiate('de-DE', 'en-GB', 'en-GB'));
        $this->assertSame('en-GB', $negotiator->negotiate('en-GB', 'de-DE', 'de-DE'));
        $this->assertSame('en-GB', $negotiator->defaultLocale());
    }

    public function testValidPersistedSelectionOverridesHeaderAndInvalidPersistedStateIsIgnored(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');

        $this->assertSame('en-GB', $negotiator->negotiate(null, 'en-GB', 'de-DE'));
        $this->assertSame('de-DE', $negotiator->negotiate(null, 'de-DE', 'en-GB'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, 'fr-FR', 'en-GB'));
        $this->assertSame('de-DE', $negotiator->negotiate(null, 'de', 'fr-FR'));
    }

    public function testNegotiatesSupportedHeaderLocalesByQualityThenOrder(): void
    {
        $negotiator = new LocaleNegotiator('en-GB');

        $this->assertSame('de-DE', $negotiator->negotiate(null, null, 'de-DE,de;q=0.9,en-GB;q=0.8'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'fr-FR, en-GB;q=0.8'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'de-DE;q=0.8, en-GB;q=0.9'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'en-GB;q=0.8, de-DE;q=0.8'));
        $this->assertSame('de-DE', $negotiator->negotiate(null, null, 'de, en;q=0.9'));
        $this->assertSame('de-DE', $negotiator->negotiate(null, null, 'DE-de, EN-gb;q=0.9'));
    }

    public function testFallsBackToDefaultForMissingUnsupportedOrZeroQualityHeaders(): void
    {
        $german = new LocaleNegotiator('de-DE');
        $english = new LocaleNegotiator('en-GB');

        $this->assertSame('de-DE', $german->negotiate(null, null, 'fr-FR'));
        $this->assertSame('en-GB', $english->negotiate(null, null, null));
        $this->assertSame('en-GB', $english->negotiate(null, null, ''));
        $this->assertSame('en-GB', $english->negotiate(null, null, 'de-DE;q=0, en-GB;q=0'));
        $this->assertSame('de-DE', $german->negotiate(null, null, '*'));
        $this->assertSame('de-DE', $german->negotiate(null, null, 'de-DE;q=0.5'));
    }

    public function testIgnoresMalformedHeaderEntriesWithoutRejectingValidOnes(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');

        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'de-DE;q=2, en-GB;q=0.8'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'de-DE;q=0.1234, en-GB;q=0.7'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'de-DE;q=abc, en-GB;q=0.6'));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, 'de-DE;q=0.9, en-GB;q=1.0'));
    }

    public function testRejectsInvalidExplicitSelectionAndDefaultLocale(): void
    {
        $negotiator = new LocaleNegotiator('en-GB');

        foreach (['fr-FR', '', 'de'] as $explicit) {
            $this->assertThrows(
                static fn() => $negotiator->negotiate($explicit, 'en-GB', 'de-DE'),
                \InvalidArgumentException::class
            );
        }
        $this->assertThrows(
            static fn() => new LocaleNegotiator('fr-FR'),
            \InvalidArgumentException::class
        );
    }

    public function testOverCeilingHeadersFallBackWithoutBeingParsedOrRejected(): void
    {
        $negotiator = new LocaleNegotiator('en-GB');
        $sixteenEntries = implode(',', array_fill(0, 16, 'de-DE'));
        $seventeenEntries = implode(',', array_fill(0, 17, 'de-DE'));

        $this->assertSame('de-DE', $negotiator->negotiate(null, null, $sixteenEntries));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, $seventeenEntries));
        $this->assertSame('en-GB', $negotiator->negotiate(null, null, str_repeat('de-DE,', 200)));
    }

    public function testBeginRequestResetsCurrentLocaleWithoutSessionAccess(): void
    {
        $negotiator = new LocaleNegotiator('de-DE');

        $this->assertSame('de-DE', $negotiator->locale());
        $negotiator->beginRequest('en-GB');
        $this->assertSame('en-GB', $negotiator->locale());
        $this->assertSame(PHP_SESSION_NONE, session_status(), 'header negotiation must not start a session');
        $negotiator->beginRequest(null);
        $this->assertSame('de-DE', $negotiator->locale(), 'a reused negotiator must reset to the new request default');
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }
}
