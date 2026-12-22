<?php

return [
    App\Providers\AppServiceProvider::class,

    // Add your module service providers here
    App\Modules\Catalog\CatalogServiceProvider::class,
    App\Modules\Identity\IdentityServiceProvider::class,
];
