# Floors over the stock image's own packages: the first Alpine revision with each security fix.
# Quoted, or the shell reads `>` as a redirect. decision: images-hold-alpine-package-floors
FROM nginx:1.31.11-alpine@sha256:05bbdd396baa23e1a0d84ea5d8794b5fc2ff3f1039570159041fd859d7fec96e
RUN apk add --no-cache 'libxml2>=2.13.9-r5' 'brotli-libs>=1.2.1-r0' 'curl>=8.23.0-r0' 'libcurl>=8.23.0-r0' 'busybox>=1.37.0-r35' 'zlib>=1.4-r0'
