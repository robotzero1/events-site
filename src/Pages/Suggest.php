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
 * Anyone tells the site about an event, with no account: what it is, a link, an email address to reply to and a
 * poster, sent on to the API (`POST /suggestions`), which keeps it for an Approver. Taken, the visitor is sent on to
 * the thank-you (`?sent=1`), so that reloading sends nothing again. What the API refuses is said beside its field in
 * the site's own words, with what was typed kept.
 *
 * The two quiet checks (`QuietChecks`) turn away what a program sends: it is given the same thank-you and nothing
 * reaches the API, so it learns nothing from it.
 */
final class Suggest implements Page
{
    /** What the visitor fills in, as the API names each. */
    private const FIELDS = ['content', 'link', 'email'];

    private readonly QuietChecks $checks;

    public function __construct(string $secret)
    {
        $this->checks = new QuietChecks($secret, 'suggest');
    }

    public function show(Route $route, Asking $asking, Visit $visit): Shown
    {
        $strings = new Strings($route->language);

        if (!$visit->isPost()) {
            return isset($route->filters['sent'])
                ? new Shown('pages/suggested.twig', [], $strings->get('suggest.thanksTitle'), null, indexed: false)
                : $this->form($route, $asking, $strings);
        }

        $sent = Shown::redirect(Addresses::of('suggest', $route->language, filters: ['sent' => '1']));
        $typed = array_map(fn (string $field) => trim($visit->field($field)), array_combine(self::FIELDS, self::FIELDS));

        // A program: the same thank-you, and nothing sent.
        if ($this->checks->caught($visit, $asking->time())) {
            return $sent;
        }

        if ($this->checks->stale($visit, $asking->time())) {
            return $this->form($route, $asking, $strings, $typed, ['form' => $strings->get('suggest.stale')]);
        }

        $poster = $visit->files['poster'] ?? null;

        if ($poster !== null && !$poster->arrived()) {
            return $this->form($route, $asking, $strings, $typed, ['poster' => $strings->get($poster->tooBig() ? 'suggest.refused.posterSize' : 'suggest.refused.poster')]);
        }

        try {
            $asking->post('/suggestions', array_filter($typed, fn (string $value) => $value !== ''), $poster !== null ? ['poster' => $poster] : []);
        } catch (Refused $refused) {
            return $this->form($route, $asking, $strings, $typed, $refused->isTooOften()
                ? ['form' => $strings->get('suggest.tooOften')]
                : self::refusals($refused, $strings, $poster !== null));
        } catch (Unavailable) {
            return $this->form($route, $asking, $strings, $typed, ['form' => $strings->get('suggest.unavailable')]);
        }

        return $sent;
    }

    /**
     * The form, with what was typed and what was refused, and the time it is shown signed afresh.
     *
     * @param array<string, string> $typed
     * @param array<string, string> $refusals
     */
    private function form(Route $route, Asking $asking, Strings $strings, array $typed = [], array $refusals = []): Shown
    {
        return new Shown('pages/suggest.twig', [
            'typed' => $typed,
            'refusals' => $refusals,
            ...$this->checks->fields($asking->time()),
        ], $strings->get('suggest.title'), $strings->get('suggest.description'), scripts: ['suggest.js']);
    }

    /** @return array<string, string> the site's own words for each field the API refused */
    private static function refusals(Refused $refused, Strings $strings, bool $withPoster): array
    {
        $refusals = [];

        foreach (array_keys($refused->fields) as $field) {
            $ours = in_array($field, ['content', 'link', 'email', 'poster'], true) ? $field : 'form';
            $refusals[$ours] = $strings->get($ours === 'form' ? 'suggest.unavailable' : "suggest.refused.{$ours}");
        }

        // A poster cannot be kept in the form: it is to be chosen again.
        if ($withPoster && !isset($refusals['poster'])) {
            $refusals['posterAgain'] = $strings->get('suggest.posterAgain');
        }

        return $refusals;
    }
}
