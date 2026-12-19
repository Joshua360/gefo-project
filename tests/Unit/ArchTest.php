<?php

arch('no debugging calls are left in the code')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('no insecure functions (eval, md5, rand and similar)')
    ->preset()->security();
