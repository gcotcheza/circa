# PHP is pinned to a patch release and an image digest

PHP 8.5.13 fixes 18 CVEs, so the app image moves to it now. `docker/app/Dockerfile`
used the floating `php:8.5-fpm-alpine`, which resolves to whatever 8.5 release is
newest when the image happens to be built. It now names the exact tag and the digest
that tag resolved to when it was pinned:
`php:8.5.13-fpm-alpine3.24@sha256:51414d5291758fe27f58a64c7e8a078465d32cc7dcef7bda803f5b36019802e0`.
The digest is there because upstream rebuilds an exact tag whenever Alpine refreshes,
so the tag alone can resolve to a different image from one build to the next, and a
deploy could build an image the gate never saw.

`composer.json` gains `config.platform.php` `8.5.13`, so `composer update` on a host
with a different PHP resolves the way the image will; the lock records it as
`platform-overrides`. Beyond that block, it changed only the lock's content hash: no
package moved. `require.php` stays `^8.3`.

The price: an Alpine security refresh under the same PHP patch no longer arrives on a
rebuild. Picking it up is a change that moves the digest, and the digest moves with
the tag, in the same commit.

This repository normally receives changes like this one through the sync from the
upstream repository it is published from. This one change came directly instead,
because the fix should not wait for the next sync; that sync must carry the same
pins, or it would undo them. Upstream also has a test that holds the pins and the
image together; this repository has no such test, so none was added here.
