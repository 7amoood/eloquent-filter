<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Request Key
    |--------------------------------------------------------------------------
    |
    | The request parameter key that contains the filter data.
    | e.g. ?filter[sort][key]=name&filter[search]=hello
    |
    */
    'request_key'            => 'filter',

    /*
    |--------------------------------------------------------------------------
    | Default Limit
    |--------------------------------------------------------------------------
    |
    | The maximum number of rows allowed when a model does not define
    | its own $filterLimit property. Set to null to disable limiting.
    |
    */
    'default_limit'          => 25,

    /*
    |--------------------------------------------------------------------------
    | Default Sort Direction
    |--------------------------------------------------------------------------
    |
    | The default sort direction used when the request does not specify one.
    |
    */
    'default_sort_direction' => 'asc',

];
