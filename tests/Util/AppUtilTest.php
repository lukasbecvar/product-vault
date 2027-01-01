<?php

namespace App\Tests\Util;

use App\Util\AppUtil;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * Class AppUtilTest
 *
 * Test cases for app util
 *
 * @package App\Tests\Util
 */
#[AllowMockObjectsWithoutExpectations]
class AppUtilTest extends TestCase
{
    private AppUtil $appUtil;
    private KernelInterface $kernelInterface;
    private RequestStack & MockObject $requestStack;

    protected function setUp(): void
    {
        // mock dependencies
        $this->requestStack = $this->createMock(RequestStack::class);
        $this->kernelInterface = $this->createMock(KernelInterface::class);

        // create the app util instance
        $this->appUtil = new AppUtil($this->requestStack, $this->kernelInterface);
    }

    /**
     * Test validate attributes
     *
     * @return void
     */
    public function testValidateAttributes(): void
    {
        // test valid attributes
        $attributes = [
            ['name' => 'color', 'attribute-value' => 'red'],
            ['name' => 'size', 'attribute-value' => 'XXL']
        ];
        $this->assertTrue($this->appUtil->validateAttributes($attributes));

        // test invalid attributes
        $attributes = [
            ['name' => 'color', 'attribute-value' => 'red'],
            ['name' => 'size', 'attribute-value' => 'XXL'],
            ['name' => 'color']
        ];
        $this->assertFalse($this->appUtil->validateAttributes($attributes));
    }

    /**
     * Test get request uri
     *
     * @return void
     */
    public function testGetRequestUri(): void
    {
        // mock request uri
        $requestUri = 'http://localhost/test';
        $request = $this->createMock(Request::class);
        $request->method('getRequestUri')->willReturn($requestUri);
        $this->requestStack->method('getCurrentRequest')->willReturn($request);

        // call tested method
        $result = $this->appUtil->getRequestUri();

        // check result
        $this->assertEquals($requestUri, $result);
    }

    /**
     * Test get request method
     *
     * @return void
     */
    public function testGetRequestMethod(): void
    {
        // mock request method
        $requestMethod = 'GET';
        $request = $this->createMock(Request::class);
        $request->method('getMethod')->willReturn($requestMethod);
        $this->requestStack->method('getCurrentRequest')->willReturn($request);

        // call tested method
        $result = $this->appUtil->getRequestMethod();

        // check result
        $this->assertEquals($requestMethod, $result);
    }

    /**
     * Test get app root directory
     *
     * @return void
     */
    public function testGetAppRootDir(): void
    {
        // get all root dir
        $result = $this->appUtil->getAppRootDir();

        // assert result
        $this->assertIsString($result);
    }

    /**
     * Test get environment variable value
     *
     * @return void
     */
    public function testGetEnvValue(): void
    {
        $_ENV['TEST_KEY'] = 'test-value';
        $this->assertSame('test-value', $this->appUtil->getEnvValue('TEST_KEY'));
    }

    /**
     * Test loging enabled check
     *
     * @return void
     */
    public function testIsDatabaseLoggingEnabled(): void
    {
        $_ENV['DATABASE_LOGGING'] = 'true';
        $this->assertTrue($this->appUtil->isDatabaseLoggingEnabled());

        $_ENV['DATABASE_LOGGING'] = 'false';
        $this->assertFalse($this->appUtil->isDatabaseLoggingEnabled());
    }

    /**
     * Test dev mode check
     *
     * @return void
     */
    public function testIsDevMode(): void
    {
        $_ENV['APP_ENV'] = 'dev';
        $this->assertTrue($this->appUtil->isDevMode());

        $_ENV['APP_ENV'] = 'test';
        $this->assertTrue($this->appUtil->isDevMode());

        $_ENV['APP_ENV'] = 'prod';
        $this->assertFalse($this->appUtil->isDevMode());
    }

    /**
     * Test maintenance check
     *
     * @return void
     */
    public function testIsMaintenance(): void
    {
        $_ENV['MAINTENANCE_MODE'] = 'true';
        $this->assertTrue($this->appUtil->isMaintenance());

        $_ENV['MAINTENANCE_MODE'] = 'false';
        $this->assertFalse($this->appUtil->isMaintenance());
    }

    /**
     * Test check if registration with API endpoint is enabled
     *
     * @return void
     */
    public function testCheckIsRegistrationWithApiEndpointEnabled(): void
    {
        $_ENV['REGISTRATION_WITH_API_ENDPOINT_ENABLED'] = 'true';
        $this->assertTrue($this->appUtil->isRegistrationWithApiEndpointEnabled());

        $_ENV['REGISTRATION_WITH_API_ENDPOINT_ENABLED'] = 'false';
        $this->assertFalse($this->appUtil->isRegistrationWithApiEndpointEnabled());
    }

    /**
     * Test SSl only check
     *
     * @return void
     */
    public function testIsSslOnly(): void
    {
        $_ENV['SSL_ONLY'] = 'true';
        $this->assertTrue($this->appUtil->isSSLOnly());

        $_ENV['SSL_ONLY'] = 'false';
        $this->assertFalse($this->appUtil->isSSLOnly());
    }

    /**
     * Test check is SSL
     *
     * @return void
     */
    public function testIsSsl(): void
    {
        // test without request
        $requestStack = new RequestStack();
        $appUtil = new AppUtil($requestStack, $this->kernelInterface);
        $this->assertFalse($appUtil->isSsl());

        // test http request
        $requestStack->push(Request::create('http://localhost/'));
        $this->assertFalse($appUtil->isSsl());

        // test forwarded protocol is ignored without trusted proxy
        $requestStack->push(Request::create('http://localhost/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']));
        $this->assertFalse($appUtil->isSsl());

        // test https request
        $requestStack->push(Request::create('https://localhost/'));
        $this->assertTrue($appUtil->isSsl());
    }
}
