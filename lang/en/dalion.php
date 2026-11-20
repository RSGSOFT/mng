<?php

/*
| The outbound 1C connection (DALION OData): Settings > 1C connection and the messages of
| App\Services\Dalion\DalionException. 1C object names inside :object are 1C's own (Russian).
*/

return [

    'title' => '1C connection',
    'intro' => 'The address of 1C, the login the app uses there, and the company-wide choices taken from 1C.',
    'read_only_note' => 'The app only reads from 1C and creates Счёт documents and customers. It never changes or deletes anything in 1C.',
    'not_chosen' => '— not chosen —',
    'not_in_list' => ':name (no longer in the 1C list)',

    'status' => [
        'ready' => 'Ready',
        'incomplete' => 'Connected, company settings not complete',
        'not_configured' => 'Not set up',
    ],

    'sections' => [
        'connection' => 'Connection',
        'company' => 'Company settings from 1C',
    ],

    'fields' => [
        'url' => 'OData address',
        'login' => 'Service login',
        'password' => 'Password',
        'price_category_sell' => 'Sell price category',
        'price_category_purchase' => 'Purchase price category',
        'warehouse_main' => 'Main warehouse',
        'firm' => 'Firm',
        'currency' => 'Currency',
    ],

    'help' => [
        'url' => 'The address of the 1C base followed by /odata/standard.odata.',
        'url_from_env' => 'This address comes from the server .env file. After you save, the address saved here is used.',
        'login' => 'A 1C user the app uses to load lists and data. It needs the right to read the published objects.',
        'company' => 'Chosen once for the whole company. Every till, price checker, price tag and order uses them.',
        'company_locked' => 'Save the address, login and password first.',
        'price_category_purchase' => 'Optional. Purchase prices are visible only to the administrator and the director.',
        'saved_shown' => 'The saved choices are shown below.',
    ],

    'password' => [
        'saved' => 'Saved',
        'keep_hint' => 'Leave the field empty to keep the saved password.',
        'not_saved' => 'Not saved',
    ],

    'actions' => [
        'check' => 'Check',
        'checking' => 'Checking…',
        'load_lists' => 'Load lists from 1C',
        'loading_lists' => 'Loading lists from 1C…',
    ],

    'check' => [
        'ok' => '1C answers. Objects published in OData: :count.',
        'missing' => 'These objects the app needs are not published. Add them to the OData composition in 1C (НастройкаOData):',
        'all_published' => 'All objects the app needs are published.',
    ],

    'flash' => [
        'connection_saved' => 'The 1C connection is saved.',
        'choices_saved' => 'The company settings are saved.',
    ],

    'errors' => [
        'unauthorized' => '1C did not accept the login. Check the login and the password of the 1C user.',
        'forbidden' => 'No rights to :object. Give the user rights to it in 1C.',
        'not_published' => 'The object is not published in OData: :object. Add it to the OData composition in 1C (НастройкаOData).',
        'unsupported_query' => '1C does not accept this request to :object. Tell the developer: another form of the request is needed.',
        'not_odata' => 'There is no DALION OData at the address ":url". Check the address.',
        'unreachable' => '1C does not answer at the address ":url". Check that the 1C server is running and the address is right.',
        'failed' => '1C answered with error :status for :object. Try again; if it repeats, look at the 1C event log.',
        'not_configured' => 'The 1C connection is not set up. Fill in the address, the login and the password in Settings → 1C connection.',
        'write_not_allowed' => 'The app does not create or change :object in 1C. It may only create a Счёт and a customer.',
        'lists_not_loaded' => 'Load the lists from 1C first, then choose and save.',
        'same_price_category' => 'The purchase price category must differ from the sell price category.',
        'bad_url' => 'Type the full address, starting with http or https.',
        'bad_login' => 'A 1C login cannot contain a colon.',
    ],

];
