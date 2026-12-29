<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE)]
final class SecurityHeadersSubscriber
{
    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'prod',
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $isDev = 'dev' === $this->environment;
        $devOrigins = $isDev ? ' http:' : '';
        $devConnect = $isDev ? ' ws: wss: http:' : '';

        $headers = $event->getResponse()->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $headers->set(
            'Content-Security-Policy',
            "default-src 'self'; "
            ."script-src 'self' 'unsafe-inline' blob:{$devOrigins}; "
            ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com{$devOrigins}; "
            ."font-src 'self' https://fonts.gstatic.com data:{$devOrigins}; "
            ."img-src 'self' data: blob:{$devOrigins}; "
            ."worker-src 'self' blob:; "
            ."connect-src 'self'{$devConnect}; "
            ."frame-src 'self' blob:; "
            ."object-src 'none'; "
            ."base-uri 'self'; "
            ."form-action 'self'; "
            ."frame-ancestors 'self'"
        );
    }
}
