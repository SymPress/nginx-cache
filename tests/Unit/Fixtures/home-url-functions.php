<?php

declare(strict_types=1);

// Site address from HOME_FIXTURE; loaded only in isolated generator tests.
function home_url(string $path = ''): string
{
    return HOME_FIXTURE . $path;
}
