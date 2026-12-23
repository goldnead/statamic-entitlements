<?php

use Goldnead\Entitlements\Events\EntitlementGranted;
use Goldnead\Entitlements\Events\EntitlementRenewed;
use Goldnead\Entitlements\Events\EntitlementRevoked;
use Goldnead\Entitlements\Facades\Entitlements;
use Goldnead\Entitlements\Models\Entitlement;
use Goldnead\Entitlements\Support\ListenerFailed;
use Goldnead\Entitlements\Support\SubjectReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;

/**
 * Die Events versprechen, dass die Zeile committet ist. Schreibt der Aufrufer
 * in seiner eigenen Transaktion (statamic-payments prüft dort, ob das Geld noch
 * da ist), muss das Event auf deren Commit warten: ein Job aus einem Listener
 * liefe sonst los, bevor es die Zeile gibt, und nach einem Rollback wäre ein
 * Zugang gemeldet, den es nie gab.
 */
beforeEach(function () {
    $this->subject = new SubjectReference('user', '42');
    $this->heard = [];

    foreach ([EntitlementGranted::class, EntitlementRenewed::class, EntitlementRevoked::class] as $event) {
        Event::listen($event, function (object $e): void {
            $this->heard[] = class_basename($e).' '.$e->entitlement->product_slug;
        });
    }
});

it('announces a change after the outer transaction is committed', function () {
    DB::transaction(function (): void {
        $grant = Entitlements::grant($this->subject, 'kurs-a', 'manual', 'a', expiresAt: now()->addDay());
        Entitlements::renew($this->subject, 'kurs-a', now()->addMonth());
        Entitlements::revoke($grant, 'Test');

        expect($this->heard)->toBe([]);
    });

    expect($this->heard)->toBe(['EntitlementGranted kurs-a', 'EntitlementRenewed kurs-a', 'EntitlementRevoked kurs-a']);
});

it('announces nothing that was rolled back', function () {
    rescue(fn () => DB::transaction(function (): void {
        Entitlements::grant($this->subject, 'kurs-zurueck', 'manual', 'a');

        throw new RuntimeException('zurück');
    }), report: false);

    // Nur die eigene Zeile: Auf MySQL lassen andere Tests committete Zeilen liegen.
    expect($this->heard)->toBe([])
        ->and(Entitlement::where('product_slug', 'kurs-zurueck')->exists())->toBeFalse();
});

it('reports a listener that fails after the commit, and still announces the rest', function () {
    Exceptions::fake();

    Event::listen(EntitlementGranted::class, function (EntitlementGranted $e): void {
        if ($e->entitlement->product_slug === 'kurs-a') {
            throw new RuntimeException('Mailserver weg');
        }

        $this->heard[] = 'zweiter Listener '.$e->entitlement->product_slug;
    });

    DB::transaction(function (): void {
        Entitlements::grant($this->subject, 'kurs-a', 'manual', 'a');
        Entitlements::grant($this->subject, 'kurs-b', 'manual', 'b');
    });

    expect($this->heard)->toBe(['EntitlementGranted kurs-a', 'EntitlementGranted kurs-b', 'zweiter Listener kurs-b']);
    Exceptions::assertReported(fn (ListenerFailed $e): bool => $e->getPrevious()?->getMessage() === 'Mailserver weg');
});

it('still lets a failing listener reach the caller outside a transaction', function () {
    Event::listen(EntitlementGranted::class, fn () => throw new RuntimeException('Mailserver weg'));

    Entitlements::grant($this->subject, 'kurs-a', 'manual', 'a');
})->throws(RuntimeException::class, 'Mailserver weg');
