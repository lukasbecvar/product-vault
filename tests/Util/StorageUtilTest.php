<?php

namespace App\Tests\Util;

use App\Util\AppUtil;
use App\Util\StorageUtil;
use App\Manager\ErrorManager;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\HttpFoundation\JsonResponse;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

/**
 * Class StorageUtilTest
 *
 * Test cases for storage resource manager util
 *
 * @package App\Tests\Util
 */
#[AllowMockObjectsWithoutExpectations]
class StorageUtilTest extends TestCase
{
    private StorageUtil $storageUtil;
    private AppUtil & MockObject $appUtilMock;
    private ErrorManager & MockObject $errorManagerMock;

    protected function setUp(): void
    {
        // mock dependencies
        $this->appUtilMock = $this->createMock(AppUtil::class);
        $this->errorManagerMock = $this->createMock(ErrorManager::class);

        // create storage util instance
        $this->storageUtil = new StorageUtil($this->appUtilMock, $this->errorManagerMock);
    }

    /**
     * Test prepare storage directories
     *
     * @return void
     */
    public function testPrepareStorageDirectories(): void
    {
        // mock APP_ENV
        $this->appUtilMock->method('getEnvValue')->willReturn('test');

        // call test method
        $this->storageUtil->prepereStorageDirectories();

        // check if directories exist
        $this->assertTrue(file_exists(__DIR__ . '/../../storage/test'));
        $this->assertTrue(file_exists(__DIR__ . '/../../storage/test/icons'));
        $this->assertTrue(file_exists(__DIR__ . '/../../storage/test/images'));
    }

    /**
     * Test create storage resource with invalid sub path
     *
     * @return void
     */
    public function testCreateStorageResourceWithInvalidSubPath(): void
    {
        // mock APP_ENV
        $this->appUtilMock->method('getEnvValue')->willReturn('test');

        // expect error handling
        $this->errorManagerMock->expects($this->once())->method('handleError')->with(
            $this->stringContains('Invalid resource type'),
            JsonResponse::HTTP_INTERNAL_SERVER_ERROR
        );

        // call test method
        $this->storageUtil->createStorageResource('invalid_type', 'test.txt', 'content');
    }

    /**
     * Test get storage resource with invalid sub path
     *
     * @return void
     */
    public function testGetStorageResourceWithInvalidSubPath(): void
    {
        // mock APP_ENV
        $this->appUtilMock->method('getEnvValue')->willReturn('test');

        // expect error handling
        $this->errorManagerMock->expects($this->once())->method('handleError')->with(
            $this->stringContains('Invalid resource type'),
            JsonResponse::HTTP_INTERNAL_SERVER_ERROR
        );

        // call test method
        $this->storageUtil->getStorageResource('invalid_type', 'test.txt');
    }

    /**
     * Test get storage resource with invalid sub path
     *
     * @return void
     */
    public function testDeleteStorageResourceWithInvalidSubPath(): void
    {
        // mock APP_ENV
        $this->appUtilMock->method('getEnvValue')->willReturn('test');

        // expect error handling
        $this->errorManagerMock->expects($this->once())->method('handleError')->with(
            $this->stringContains('Invalid resource type'),
            JsonResponse::HTTP_INTERNAL_SERVER_ERROR
        );

        // call test method
        $this->storageUtil->deleteStorageResource('invalid_type', 'test.txt');
    }

    /**
     * Test check if resource name is valid
     *
     * @return void
     */
    public function testIsResourceNameValid(): void
    {
        // test valid names
        $this->assertTrue($this->storageUtil->isResourceNameValid('a1B2c3.png'));
        $this->assertTrue($this->storageUtil->isResourceNameValid('test-image-1.jpg'));

        // test names with path parts
        $this->assertFalse($this->storageUtil->isResourceNameValid(''));
        $this->assertFalse($this->storageUtil->isResourceNameValid('..'));
        $this->assertFalse($this->storageUtil->isResourceNameValid('.env'));
        $this->assertFalse($this->storageUtil->isResourceNameValid("image.png\n"));
        $this->assertFalse($this->storageUtil->isResourceNameValid('../../../.env'));
        $this->assertFalse($this->storageUtil->isResourceNameValid('..\\..\\.env'));
    }

    /**
     * Test get storage resource outside of storage directory
     *
     * @return void
     */
    public function testGetStorageResourceOutsideOfStorageDirectory(): void
    {
        // mock env name
        $this->appUtilMock->method('getEnvValue')->willReturn('test');
        $this->storageUtil->prepereStorageDirectories();

        // assert result
        $this->assertNull($this->storageUtil->getStorageResource('icons', '../../../composer.json'));
        $this->assertFalse($this->storageUtil->checkIfAssetsExist('icons', '../../../composer.json'));
    }
}
