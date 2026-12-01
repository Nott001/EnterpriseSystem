<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Catalog\Http\DiscountTypesController;
use Modules\Catalog\Http\ProductsController;
use Modules\Catalog\Http\ProfilesController;
use Modules\Catalog\Http\TerminalsController;

/*
| Catalog routes (spec 08 §5, ADR 029), mounted under /api/v1. Reads need catalog.read (Super Admin, Admin,
| Auditor); writes need catalog.manage. "a|b" in a permission guard means either.
*/
$ulid = '[0-9A-HJKMNP-TV-Z]{26}';
$read = 'permission:catalog.read';
$manage = 'permission:catalog.manage';

Route::name('catalog.')->prefix('catalog')->group(function () use ($ulid, $read, $manage): void {
    Route::get('products', [ProductsController::class, 'index'])->middleware($read)->name('products.index');
    Route::post('products', [ProductsController::class, 'store'])->middleware($manage)->name('products.store');
    Route::prefix('products/{product}')->where(['product' => $ulid])->name('products.')->group(function () use ($read, $manage): void {
        Route::get('/', [ProductsController::class, 'show'])->middleware($read)->name('show');
        Route::patch('/', [ProductsController::class, 'update'])->middleware($manage)->name('update');
        Route::delete('/', [ProductsController::class, 'destroy'])->middleware($manage)->name('destroy');
        Route::put('modifiers', [ProductsController::class, 'modifiers'])->middleware($manage)->name('modifiers');
        Route::put('components', [ProductsController::class, 'components'])->middleware($manage)->name('components');
        Route::get('image', [ProductsController::class, 'image'])->middleware('permission:catalog.read|pos.sell')->name('image.show');
        Route::post('image', [ProductsController::class, 'uploadImage'])->middleware([$manage, 'throttle:uploads'])->name('image.store');
        Route::delete('image', [ProductsController::class, 'removeImage'])->middleware($manage)->name('image.destroy');
    });

    Route::get('profiles', [ProfilesController::class, 'index'])->middleware($read)->name('profiles.index');
    Route::post('profiles', [ProfilesController::class, 'store'])->middleware($manage)->name('profiles.store');
    Route::prefix('profiles/{profile}')->where(['profile' => $ulid])->name('profiles.')->group(function () use ($ulid, $read, $manage): void {
        Route::get('/', [ProfilesController::class, 'show'])->middleware($read)->name('show');
        Route::patch('/', [ProfilesController::class, 'update'])->middleware($manage)->name('update');
        Route::post('duplicate', [ProfilesController::class, 'duplicate'])->middleware($manage)->name('duplicate');
        Route::post('archive', [ProfilesController::class, 'archive'])->middleware($manage)->name('archive');
        Route::post('unarchive', [ProfilesController::class, 'unarchive'])->middleware($manage)->name('unarchive');
        Route::get('logo', [ProfilesController::class, 'logo'])->middleware('permission:catalog.read|pos.sell')->name('logo.show');
        Route::post('logo', [ProfilesController::class, 'uploadLogo'])->middleware([$manage, 'throttle:uploads'])->name('logo.store');
        Route::delete('logo', [ProfilesController::class, 'removeLogo'])->middleware($manage)->name('logo.destroy');
        Route::get('pages', [ProfilesController::class, 'pages'])->middleware($read)->name('pages.index');
        Route::post('pages', [ProfilesController::class, 'storePage'])->middleware($manage)->name('pages.store');
        Route::put('pages/order', [ProfilesController::class, 'orderPages'])->middleware($manage)->name('pages.order');
        Route::put('products/{product}/attributes', [ProfilesController::class, 'productAttributes'])->middleware($manage)
            ->where('product', $ulid)->name('products.attributes');
        Route::post('validate', [ProfilesController::class, 'validateDraft'])->middleware($manage)->name('validate');
        Route::post('publish', [ProfilesController::class, 'publish'])->middleware([$manage, 'reauth'])->name('publish');
        Route::get('versions', [ProfilesController::class, 'versions'])->middleware($read)->name('versions.index');
        Route::get('versions/{version}', [ProfilesController::class, 'version'])->middleware($read)->where('version', '[1-9][0-9]{0,8}')->name('versions.show');
        Route::post('versions/{version}/restore', [ProfilesController::class, 'restore'])->middleware($manage)->where('version', '[1-9][0-9]{0,8}')->name('versions.restore');
    });

    Route::patch('pages/{page}', [ProfilesController::class, 'updatePage'])->middleware($manage)->where('page', $ulid)->name('pages.update');
    Route::delete('pages/{page}', [ProfilesController::class, 'destroyPage'])->middleware($manage)->where('page', $ulid)->name('pages.destroy');
    Route::put('pages/{page}/items', [ProfilesController::class, 'replaceItems'])->middleware($manage)->where('page', $ulid)->name('pages.items');

    Route::get('discount-types', [DiscountTypesController::class, 'index'])->middleware($read)->name('discount-types.index');
    Route::post('discount-types', [DiscountTypesController::class, 'store'])->middleware($manage)->name('discount-types.store');
    Route::get('discount-types/{discountType}', [DiscountTypesController::class, 'show'])->middleware($read)->where('discountType', $ulid)->name('discount-types.show');
    Route::patch('discount-types/{discountType}', [DiscountTypesController::class, 'update'])->middleware($manage)->where('discountType', $ulid)->name('discount-types.update');

    Route::get('terminals', [TerminalsController::class, 'index'])->middleware($read)->name('terminals.index');
    Route::post('terminals', [TerminalsController::class, 'store'])->middleware($manage)->name('terminals.store');
    Route::get('terminals/eligible-users', [TerminalsController::class, 'eligibleUsers'])->middleware($manage)->name('terminals.eligible-users');
    Route::prefix('terminals/{terminal}')->where(['terminal' => $ulid])->name('terminals.')->group(function () use ($read, $manage): void {
        Route::get('/', [TerminalsController::class, 'show'])->middleware($read)->name('show');
        Route::patch('/', [TerminalsController::class, 'update'])->middleware($manage)->name('update');
        Route::put('profiles', [TerminalsController::class, 'profiles'])->middleware($manage)->name('profiles');
        Route::put('users', [TerminalsController::class, 'users'])->middleware($manage)->name('users');
    });
});

Route::get('pos/terminals/{terminal}/layout', [TerminalsController::class, 'layout'])
    ->middleware('permission:pos.sell')->where('terminal', $ulid)->name('pos.terminals.layout');
