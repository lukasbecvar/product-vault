<?php

namespace App\Tests\Middleware;

use App\Util\AppUtil;
use App\Manager\ErrorManager;
use App\Manager\CacheManager;
use PHPUnit\Framework\TestCase;
use App\Middleware\RateLimitMiddleware;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * Class RateLimitMiddlewareTest
 *
 * Test cases for rate limit middleware
 *
 * @package App\Tests\Middleware
 */
#[AllowMockObjectsWithoutExpectations]
class RateLimitMiddlewareTest extends TestCase
{
    private RateLimitMiddleware $middleware;
    private AppUtil & MockObject $appUtilMock;
    private CacheManager & MockObject $cacheManagerMock;
    private ErrorManager & MockObject $errorManagerMock;
    private RequestEvent & MockObject $requestEventMock;

    protected function setUp(): void
    {
        // mock dependencies
        $this->appUtilMock = $this->createMock(AppUtil::class);
        $this->cacheManagerMock = $this->createMock(CacheManager::class);
        $this->errorManagerMock = $this->createMock(ErrorManager::class);
        $this->requestEventMock = $this->createMock(RequestEvent::class);

        // instantiate tested middleware
        $this->middleware = new RateLimitMiddleware(
            $this->appUtilMock,
            $this->cacheManagerMock,
            $this->errorManagerMock
        );

        $request = new Request();
        $this->requestEventMock->method('getRequest')->willReturn($request);
    }

    /**
     * Test request when rate limit is disabled
     *
     * @return void
     */
    public function testRequestWhenRateLimitDisabled(): void
    {
        // simulate rate limit disabled
        $this->appUtilMock->expects($this->atLeastOnce())->method('getEnvValue')->with('RATE_LIMIT_ENABLED')->willReturn('false');

        // expect cache manager to not be called
        $this->cacheManagerMock->expects($this->never())->method('incrementCacheValue');

        // call tested middleware
        $this->middleware->onKernelRequest($this->requestEventMock);
    }

    /**
     * Test request when current value is less than limit
     *
     * @return void
     */
    public function testSubsequentRequestWithinLimit(): void
    {
        // simulate env configuration
        $this->appUtilMock->method('getEnvValue')->willReturnMap([
            ['RATE_LIMIT_ENABLED', 'true'],
            ['RATE_LIMIT_INTERVAL', '60'],
            ['RATE_LIMIT_LIMIT', '100']
        ]);

        // simulate last request within limit
        $this->cacheManagerMock->expects($this->once())->method('incrementCacheValue')
            ->with($this->stringContains('rate_limit:'), 60)->willReturn(100);

        // expect error manager to not be called
        $this->errorManagerMock->expects($this->never())->method('handleError');

        // call tested middleware
        $this->middleware->onKernelRequest($this->requestEventMock);
    }

    /**
     * Test request when current value is greater than limit
     *
     * @return void
     */
    public function testRequestExceedingLimit(): void
    {
        // simulate env configuration
        $this->appUtilMock->method('getEnvValue')->willReturnMap([
            ['RATE_LIMIT_ENABLED', 'true'],
            ['RATE_LIMIT_INTERVAL', '60'],
            ['RATE_LIMIT_LIMIT', '100']
        ]);

        // simulate cache manager to return value over limit
        $this->cacheManagerMock->method('incrementCacheValue')->willReturn(101);

        // expect error manager to be called
        $this->errorManagerMock->expects($this->once())->method('handleError');

        // call tested middleware
        $this->middleware->onKernelRequest($this->requestEventMock);
    }
}
