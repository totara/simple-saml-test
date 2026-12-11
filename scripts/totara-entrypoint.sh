#!/bin/sh
set -e

# An empty volume or bind mount over the cert directory starts without keys.
generate-certificates.sh

# A bind-mounted directory arrives owned by the host user, and the SP list is written by apache.
if ! su www-data -s /bin/sh -c 'test -w /var/www/metadata_storage'; then
    chown www-data /var/www/metadata_storage
fi

# Forward each port in HOST_FORWARD_PORTS from the container's loopback to the Docker host. curl, and so PHP, always
# resolves *.localhost names to loopback and ignores /etc/hosts, so this is the only way for the IdP to fetch metadata
# from a Totara site such as https://test.totara.localhost:9485.
if [ -n "$HOST_FORWARD_PORTS" ]; then
    if ! getent hosts host.docker.internal >/dev/null; then
        echo "HOST_FORWARD_PORTS is set but host.docker.internal does not resolve. Add --add-host host.docker.internal:host-gateway." >&2
        exit 1
    fi
    for port in $(echo "$HOST_FORWARD_PORTS" | tr ',' ' '); do
        case "$port" in
            ''|*[!0-9]*)
                echo "HOST_FORWARD_PORTS: skipping '$port', not a port number." >&2
                continue
                ;;
        esac
        if [ "$port" = "$LISTEN_PORT" ]; then
            echo "HOST_FORWARD_PORTS: skipping $port, it is the LISTEN_PORT." >&2
            continue
        fi
        socat "TCP-LISTEN:$port,bind=127.0.0.1,fork,reuseaddr" "TCP:host.docker.internal:$port" &
        echo "Forwarding 127.0.0.1:$port to host.docker.internal:$port" >&2
    done
fi

exec docker-php-entrypoint "$@"
