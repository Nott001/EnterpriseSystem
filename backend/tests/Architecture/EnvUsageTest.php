<?php

declare(strict_types=1);

pest()->group('control:CRY-04');

// env() is read only in config/ (config caching would otherwise break it).
arch('modules never call env()')->expect('env')->not->toBeUsedIn('Modules');

arch('the app layer never calls env()')->expect('env')->not->toBeUsedIn('App');
