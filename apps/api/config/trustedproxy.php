<?php

declare(strict_types=1);

/*
 * PL-8 Part P (plan §2.12, tech-debt 168; reviewer ruling 2b of 2026-12-09). Laravel's TrustProxies middleware reads
 * `trustedproxy.proxies` itself.
 *
 *   TRUSTED_PROXIES   a comma-separated list of the ADDRESSES (or address ranges) of the load balancer or proxy in front of the API,
 *                     e.g. `10.0.0.0/16`. Unset or empty: no proxy is trusted, exactly as before PL-8 (local and CI).
 *
 * What a trusted proxy is believed about: the visitor's address (`X-Forwarded-For`), the scheme (`X-Forwarded-Proto`) and the port
 * (`X-Forwarded-Port`); never the host (`X-Forwarded-Host` is not trusted, ruling 2b), never the AWS-ELB-only header. The headers are
 * set in bootstrap/app.php (`trustProxies(headers: ...)`).
 *
 * `*` would mean "every caller is a proxy": anyone who can reach the API directly could then claim any visitor address (per-address
 * limits and the address in audit rows) and claim https. List the proxy's own addresses instead; use `*` only if the API can be
 * reached through the proxy and nothing else.
 */
return [
    'proxies' => (string) env('TRUSTED_PROXIES', '') === '' ? null : (string) env('TRUSTED_PROXIES'),
];
