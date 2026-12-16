<?php

declare(strict_types=1);

namespace EventsSite\Pages;

use EventsSite\Addresses;
use EventsSite\Api\Asking;
use EventsSite\Api\Refused;
use EventsSite\Api\Unavailable;
use EventsSite\Route;
use EventsSite\Strings;
use EventsSite\Visit;

/**
 * Anyone writes to whoever runs the site, with no account and no address of theirs on the site: a name, an email
 * address to be answered at and a message, all three required, sent on to the API (`POST /messages`), which keeps it
 * and mails it on. Taken, the visitor is sent on to the thank-you (`?sent=1`), so that reloading sends nothing again.
 * What the API refuses is said beside its field in the site's own words, with what was typed kept.
 *
 * The Suggest form's two quiet checks (`QuietChecks`), signed for this form, turn away what a program sends: it is
 * given the same thank-you and nothing reaches the API.
 */
final class Contact implements Page
{
    /** What the visitor fills in, as the API names each. */
    private const FIELDS = ['name', 'email', 'message'];

    private readonly QuietChecks $checks;

    public function __construct(string $secret)
    {
        $this->checks = new QuietChecks($secret, 'contact');
    }

    public function show(Route $route, Asking $asking, Visit $visit): Shown
    {
        $strings = new Strings($route->language);

        if (!$visit->isPost()) {
            return isset($route->filters['sent'])
                ? new Shown('pages/contacted.twig', [], $strings->get('contact.thanksTitle'), null, indexed: false)
                : $this->form($asking, $strings);
        }

        $sent = Shown::redirect(Addresses::of('contact', $route->language, filters: ['sent' => '1']));
        $typed = array_map(fn (string $field) => trim($visit->field($field)), array_combine(self::FIELDS, self::FIELDS));

        // A program: the same thank-you, and nothing sent.
        if ($this->checks->caught($visit, $asking->time())) {
            return $sent;
        }

        if ($this->checks->stale($visit, $asking->time())) {
            return $this->form($asking, $strings, $typed, ['form' => $strings->get('contact.stale')]);
        }

        try {
            // Every field, filled in or not: each is required, and the API says which is missing.
            $asking->post('/messages', $typed);
        } catch (Refused $refused) {
            return $this->form($asking, $strings, $typed, $refused->isTooOften()
                ? ['form' => $strings->get('contact.tooOften')]
                : self::refusals($refused, $strings));
        } catch (Unavailable) {
            return $this->form($asking, $strings, $typed, ['form' => $strings->get('contact.unavailable')]);
        }

        return $sent;
    }

    /**
     * The form, with what was typed and what was refused, and the time it is shown signed afresh.
     *
     * @param array<string, string> $typed
     * @param array<string, string> $refusals
     */
    private function form(Asking $asking, Strings $strings, array $typed = [], array $refusals = []): Shown
    {
        return new Shown('pages/contact.twig', [
            'typed' => $typed,
            'refusals' => $refusals,
            ...$this->checks->fields($asking->time()),
        ], $strings->get('contact.title'), $strings->get('contact.description'));
    }

    /** @return array<string, string> the site's own words for each field the API refused */
    private static function refusals(Refused $refused, Strings $strings): array
    {
        $refusals = [];

        foreach (array_keys($refused->fields) as $field) {
            $ours = in_array($field, self::FIELDS, true) ? $field : 'form';
            $refusals[$ours] = $strings->get($ours === 'form' ? 'contact.unavailable' : "contact.refused.{$ours}");
        }

        return $refusals;
    }
}
