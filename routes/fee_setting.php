<?php

// The "Fees & commission" page is hidden: prices are typed on each student and class. The values saved there are
// still used as defaults (App\Models\Setting). To bring the page back, put these routes and the menu line
// (layouts/partials/sidebar.blade.php) back:
//
// Route::prefix('/fee-setting')->as('fee_setting.')->middleware(['auth', 'superadmin'])->group(function () {
//     Route::get('/', 'FeeSettingController@edit')->name('edit');
//     Route::post('/', 'FeeSettingController@update')->name('update');
// });
