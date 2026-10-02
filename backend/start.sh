#!/bin/sh
# Container entry point on Vercel.
#
# FrankenPHP 1.12 can open its port some 50 to 150 ms before its PHP threads exist (Caddy starts
# its apps in no set order), and a request that arrives in that gap is never answered: it waits on
# a channel that is only created later. Vercel hands over the waiting request the moment the port
# opens, so about half of all cold starts left a request hanging until the 300 second limit.
#
# So FrankenPHP listens on an internal port (see Caddyfile), and the public port is opened only
# once PHP has answered a request. A probe that lands in the gap itself just times out and is retried.
(
    until wget -q -T 1 -O /dev/null http://127.0.0.1:9180/ready.php; do sleep 0.1; done
    exec socat TCP-LISTEN:"${PORT:-80}",fork,reuseaddr TCP:127.0.0.1:9180
) &

exec frankenphp run --config /etc/caddy/Caddyfile
