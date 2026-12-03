<?php

use Illuminate\Support\Facades\File;

test('only the layouts and the error layout contain a full HTML document', function () {
    // layouts/print: the receipt print page's own layout (L13, plan section 17: print layouts stay separate from the shell).
    $allowed = ['layouts/app.blade.php', 'layouts/auth.blade.php', 'layouts/print.blade.php', 'errors/layout.blade.php'];
    $offenders = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $relative = str_replace('\\', '/', $file->getRelativePathname());
        $contents = $file->getContents();

        if (preg_match('/<!doctype|<html[\s>]|<\/html>/i', $contents) && ! in_array($relative, $allowed, true)) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([]);
});

test('every page view extends one of the layouts', function () {
    $pageFolders = ['dashboard', 'preview'];

    foreach ($pageFolders as $folder) {
        foreach (File::allFiles(resource_path('views/'.$folder)) as $file) {
            expect($file->getContents())->toContain("@extends('layouts.app')");
        }
    }
});

test('views are organised by feature with no admin folder', function () {
    expect(is_dir(resource_path('views/admin')))->toBeFalse();
});

test('the dashboard and the preview share the one shell', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $branch);

    foreach (['/dashboard', route('preview.components')] as $url) {
        $this->actingAs($admin)->get($url)->assertOk()
            ->assertSee('id="appSidebar"', false)
            ->assertSee('id="appTopbar"', false)
            ->assertSee('id="appFooter"', false)
            ->assertSee('id="toastStack"', false)
            ->assertSee('id="confirmModal"', false);
    }
});
