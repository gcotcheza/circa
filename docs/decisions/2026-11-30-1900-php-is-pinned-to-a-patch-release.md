# PHP is pinned to a patch release

Card 1175: `composer.json` sets `config.platform.php` and `docker/app/Dockerfile`
names the exact PHP image (`php:8.5.13-fpm-alpine3.24`), and the two carry the
same version. The lock is then resolved for the PHP that production runs, not for
whichever PHP ran composer (S5), and a rebuild cannot quietly move PHP under it.

The price is that a PHP security release no longer arrives by itself. The floating
`php:8.5-fpm-alpine` picked up 8.5.13 (19 November 2026, 18 CVEs fixed) on the
next build; an exact pin does not. So each PHP release is a bump of both pins and
a `composer update --lock`, and one carrying CVEs is S8 work, started the day it
is seen. The first pin was written at 8.5.12, already one release behind, and
review caught it; that is the failure this note exists to prevent.
