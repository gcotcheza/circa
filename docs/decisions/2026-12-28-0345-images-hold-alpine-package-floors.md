# Both images hold floors for their Alpine packages

A base image is built once and keeps the Alpine packages of that day. The stock `nginx:1.31.11-alpine` ships busybox 1.37.0-r31 and zlib 1.3.2-r1, and the pinned PHP image ships busybox 1.37.0-r31 and libxml2 2.13.9-r2, while Alpine 3.24 already carries fixes above each of them. For busybox those are CVE-2026-140044, CVE-2026-38754, CVE-2026-38753, CVE-2025-60876, CVE-2026-124747 and CVE-2026-38755, all fixed by 1.37.0-r35; for zlib it is CVE-2026-4738, fixed in 1.4-r0.

So each Dockerfile asks `apk add` for the first revision that carries the fix, as `'package>=version'`. A build that cannot get that revision fails instead of shipping the old one. The quotes are needed: without them the shell reads `>` as a redirect and apk never sees the version. brotli-libs, curl and libcurl are already at their floor in both base images; their floors stop a base image that is older from bringing the old packages back. In the app image a newer busybox restores its `unzip` applet, so the floors come before the line that removes it, and that line still checks that it is gone.

The web service used to run the floating `nginx:alpine` directly, which leaves no place to hold a floor and changes with every pull. It now runs `health-tracker/web:latest`, built from `docker/web/Dockerfile`: one nginx release pinned by digest, and one layer with the floors.

`tests/Unit/Docker/ImagePackageFloorsTest.php` compares the app image's installed packages with the floors and checks that both Dockerfiles hold exactly the listed ones. The suite runs in the app image, so it cannot see the versions inside the web image. For those the only guard is the build, which fails when a floor cannot be met.

The price: a newer nginx or Alpine arrives only when somebody moves the pin or a floor, and the floor in the test moves with it in the same commit. The web image also has to be built before it can start, which `docker compose up -d --build` does.
