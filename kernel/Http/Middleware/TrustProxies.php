<?php

namespace MacropaySolutions\Kernel\Http\Middleware;

use Closure;
use MacropaySolutions\Kernel\Http\Request;

class TrustProxies
{
    /**
     * The trusted proxies for the application.
     *
     * @var array<int, string>|string|null
     */
    protected $proxies;

    /**
     * The proxy header mappings.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        // no X-Forwarded-Host by default: an ALB passes the client's value, so url() could point to another host
//        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_PREFIX |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * Handle an incoming request.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @param \Closure $next
     * @return mixed
     *
     * @throws \Symfony\Component\HttpKernel\Exception\HttpException
     */
    public function handle(Request $request, Closure $next)
    {
        $request::setTrustedProxies([], $this->getTrustedHeaderNames());

        $this->setTrustedProxyIpAddresses($request);
        $this->normalizeForwardedPrefix($request);

        return $next($request);
    }

    /**
     * A proxy can pass a client's X-Forwarded-Prefix through: anything but a plain path could change the host
     * or inject markup in generated links, so such a header is dropped.
     */
    protected function normalizeForwardedPrefix(Request $request): void
    {
        if (!$request->headers->has('X-Forwarded-Prefix')) {
            return;
        }

        $prefixes = [];

        foreach (\explode(',', (string)$request->headers->get('X-Forwarded-Prefix')) as $prefix) {
            $prefix = \trim($prefix);

            if ('' !== $prefix && !\str_starts_with($prefix, '/')) {
                $prefix = '/' . $prefix;
            }

            if (1 !== \preg_match('#^(/[A-Za-z0-9\-._~%!$&*+;=:@]+)*/?$#D', $prefix)) {
                $request->headers->remove('X-Forwarded-Prefix');

                return;
            }

            $prefixes[] = $prefix;
        }

        $request->headers->set('X-Forwarded-Prefix', \implode(', ', $prefixes));
    }

    /**
     * Sets the trusted proxies on the request.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @return void
     */
    protected function setTrustedProxyIpAddresses(Request $request)
    {
        $trustedIps = $this->proxies() ?: config('trustedproxy.proxies');

        if (\is_null($trustedIps)) {
            return;
        }

        if ($trustedIps === '*' || $trustedIps === '**') {
            $this->setTrustedProxyIpAddressesToTheCallingIp($request);

            return;
        }

        $trustedIps = is_string($trustedIps)
            ? array_map('trim', explode(',', $trustedIps))
            : $trustedIps;

        if (is_array($trustedIps)) {
            $this->setTrustedProxyIpAddressesToSpecificIps($request, $trustedIps);
        }
    }

    /**
     * Specify the IP addresses to trust explicitly.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @param array $trustedIps
     * @return void
     */
    protected function setTrustedProxyIpAddressesToSpecificIps(Request $request, array $trustedIps)
    {
        $request->setTrustedProxies($trustedIps, $this->getTrustedHeaderNames());
    }

    /**
     * Set the trusted proxy to be the IP address calling this servers.
     *
     * @param \MacropaySolutions\Kernel\Http\Request $request
     * @return void
     */
    protected function setTrustedProxyIpAddressesToTheCallingIp(Request $request)
    {
        $request->setTrustedProxies([$request->server->get('REMOTE_ADDR')], $this->getTrustedHeaderNames());
    }

    /**
     * Retrieve trusted header name(s), falling back to defaults if config not set.
     *
     * @return int A bit field of Request::HEADER_*, to set which headers to trust from your proxies.
     */
    protected function getTrustedHeaderNames()
    {
        if (is_int($this->headers)) {
            return $this->headers;
        }

        return match ($this->headers) {
            'HEADER_X_FORWARDED_AWS_ELB' => Request::HEADER_X_FORWARDED_AWS_ELB,
            'HEADER_FORWARDED' => Request::HEADER_FORWARDED,
            'HEADER_X_FORWARDED_FOR' => Request::HEADER_X_FORWARDED_FOR,
            'HEADER_X_FORWARDED_HOST' => Request::HEADER_X_FORWARDED_HOST,
            'HEADER_X_FORWARDED_PORT' => Request::HEADER_X_FORWARDED_PORT,
            'HEADER_X_FORWARDED_PROTO' => Request::HEADER_X_FORWARDED_PROTO,
            'HEADER_X_FORWARDED_PREFIX' => Request::HEADER_X_FORWARDED_PREFIX,
            // no X-Forwarded-Host by default: an ALB passes the client's value, so url() could point to another host
            default => Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX
                | Request::HEADER_X_FORWARDED_AWS_ELB,
        };
    }

    /**
     * Get the trusted proxies.
     *
     * @return array|string|null
     */
    protected function proxies()
    {
        return $this->proxies;
    }
}
