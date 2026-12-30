# Redis is pinned by digest and runs as its own user

`docker-compose.yml` and `docker-compose.ci.yml` used floating images. A floating tag means whatever a machine last pulled, so the tests could run another version than the app, and a pull could change the version under existing data. Both files now name exact versions. Postgres and redis also carry the image digest, because a tag can be pushed again with other contents. Node only builds the assets; it has the exact version that `.nvmrc` names. `tests/Unit/Docker/PinsAgreeTest.php` keeps all of these the same.

In `docker-compose.yml` redis ran as root. The image switches to its own user only when the command is `redis-server`, and the command there is a small `sh` script that decides whether a password is set. So both compose files now say `user: '2999:2999'`. The image's own user is 999, a number that often belongs to another account on the host; 2999 rarely does.

Files that a root-run redis wrote belong to root, and 2999 cannot open them. `redis-data-owner` gives everything on the volume to 2999 and exits, and redis waits until it has succeeded. It is a separate one-shot so that only one short command runs as root, with no port and no other mount, instead of the server itself. An `up` that starts redis runs it first, unless it is given `--no-deps`.

On an empty volume, creating a container sets the owner of `/data` back to the image's own user. `docker compose up` works on a fresh volume because it creates both containers before it starts the first one. Running the one-shot by itself and creating redis afterwards does not: while the volume is still empty, redis stops with "Permission denied".

Going back to an older redis needs a copy of the volume, made while redis was stopped and before the new version first ran. Once 8.12.2 has rewritten its data file, an older version may not read it; 8.10.0 did not.

Not done here: dropping the capabilities of redis. It no longer needs to change user, so that is possible, but it is a change of its own.
