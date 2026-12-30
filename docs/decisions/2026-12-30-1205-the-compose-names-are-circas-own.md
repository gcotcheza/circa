# The compose names are circa's own

`docker-compose.yml` used to call its project `health-tracker`, and its images, network and volumes carried that name too. This code can run from more than one checkout, and on a machine where another stack has the same project name, compose treats the two as one: `up` recreates the other stack's containers, `down -v` deletes its database, and a build moves the tag its containers are recreated from.

So the project, the images (`circa/app`, `circa/web`), the network and the volumes (`circa-pgdata`, `circa-redis`) carry this repository's name, and the web container publishes on `127.0.0.1:3183` instead of 3083. Two older decisions, `the-gate-has-a-tag-of-its-own` and `images-hold-alpine-package-floors`, still show the image names of their day.

The database keeps its name, `health_tracker`. It lives inside this stack's own volume, where it can meet no other, and renaming it would be a migration for nothing.

The price: somebody who already ran circa has to copy two volumes and change one port in their own nginx. The README gives the steps; they only read the old volumes, refuse to copy a database that is still running, and refuse a new volume that already holds one.

`tests/Unit/Docker/ComposeNamesTest.php` fails if the old name or the old port comes back into `docker-compose.yml`.
