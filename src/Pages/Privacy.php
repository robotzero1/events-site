<?php

declare(strict_types=1);

namespace EventsSite\Pages;

use EventsSite\Api\Asking;
use EventsSite\Route;
use EventsSite\Strings;
use EventsSite\Visit;

/**
 * What the site keeps of what people send it and of their visits, for how long and why, and their rights: no cookies,
 * the server's records of visits, the two forms, the Search log and the backups. Its words are in the language files,
 * and must be changed with what they describe.
 */
final class Privacy implements Page
{
    public function show(Route $route, Asking $asking, Visit $visit): Shown
    {
        $strings = new Strings($route->language);

        return new Shown('pages/privacy.twig', [], $strings->get('privacy.title'), $strings->get('privacy.description'));
    }
}
