<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;

function renderField(string $markup): string
{
    // A real page gets $errors from the session middleware; a bare render needs it shared by hand.
    view()->share('errors', new ViewErrorBag);

    return Blade::render($markup);
}

test('a text field says autocomplete off unless the form replaces it, and never writes the attribute twice', function () {
    $default = renderField('<x-form.input name="a" label="A" />');
    $custom = renderField('<x-form.input name="a" label="A" autocomplete="tel" />');

    expect(substr_count($default, 'autocomplete='))->toBe(1)->and($default)->toContain('autocomplete="off"')
        ->and(substr_count($custom, 'autocomplete='))->toBe(1)->and($custom)->toContain('autocomplete="tel"')->and($custom)->not->toContain('autocomplete="off"');
});

test('a textarea writes no autocomplete attribute unless the form asks for one', function () {
    expect(renderField('<x-form.textarea name="a" label="A" />'))->not->toContain('autocomplete')
        ->and(renderField('<x-form.textarea name="a" label="A" autocomplete="street-address" />'))->toContain('autocomplete="street-address"');
});
