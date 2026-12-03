<?php

// URLs reach the module JS through data attributes rendered server-side, so
// these routes are not exported to laroute.
Route::group([
    'middleware' => ['web', 'auth', 'roles'],
    'roles'      => ['user', 'admin'],
    'prefix'     => \Helper::getSubdirectory(),
    'namespace'  => 'Modules\LinkedConversations\Http\Controllers',
], function () {
    Route::post('/linked-conversations/ajax', 'LinkedConversationsController@ajax')->name('linkedconversations.ajax');
    Route::get('/linked-conversations/ajax-html/{action}', 'LinkedConversationsController@ajaxHtml')->name('linkedconversations.ajax_html');
});

// API endpoints, only with the API & Webhooks module: its middleware checks
// the API key and, for personal keys, logs the key's owner in.
if (\Module::isActive('apiwebhooks')) {
    Route::group([
        'middleware' => ['bindings', \Modules\ApiWebhooks\Http\Middleware\ApiAuth::class],
        'prefix'     => \Helper::getSubdirectory(true).'api/',
        'namespace'  => 'Modules\LinkedConversations\Http\Controllers',
    ], function () {
        Route::get('/conversations/{conversationId}/linked_conversations', 'ApiController@index');
        Route::post('/conversations/{conversationId}/linked_conversations', 'ApiController@store');
        Route::delete('/conversations/{conversationId}/linked_conversations/{otherId}', 'ApiController@destroy');
    });
}
