<?php

namespace App\Tests\Controller\Product;

use App\Tests\CustomTestCase;
use Symfony\Component\String\ByteString;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Class ProductDataConsistencyTest
 *
 * Test cases for consistency between product management and public product endpoints
 *
 * @package App\Tests\Controller\Product
 */
class ProductDataConsistencyTest extends CustomTestCase
{
    private string $uniqueId;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->uniqueId = ByteString::fromRandom(12)->toString();
    }

    /**
     * Send request to api
     *
     * @param string $method The request method
     * @param string $uri The request uri
     * @param array<mixed> $data The request body data
     * @param bool $asAdmin Send request as admin user
     *
     * @return array<mixed> The response data
     */
    private function sendRequest(string $method, string $uri, array $data = [], bool $asAdmin = false): array
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_API_TOKEN' => $_ENV['API_TOKEN']];
        if ($asAdmin) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer ' . $this->generateJwtToken();
        }

        $this->client->request($method, $uri, [], [], $headers, json_encode($data) ?: null);

        /** @var array<mixed> $responseData */
        $responseData = json_decode(($this->client->getResponse()->getContent() ?: '{}'), true);
        return $responseData;
    }

    /**
     * Create testing product
     *
     * @param string $name The product name
     * @param array<string, string> $attributes The product attributes
     *
     * @return array<mixed> The created product data
     */
    private function createProduct(string $name, array $attributes): array
    {
        $attributeList = [];
        foreach ($attributes as $attributeName => $value) {
            $attributeList[] = ['name' => $attributeName, 'attribute-value' => $value];
        }

        $responseData = $this->sendRequest('POST', '/api/admin/product/create', [
            'name' => $name,
            'description' => 'Testing product ' . $this->uniqueId,
            'price' => '10',
            'price-currency' => 'EUR',
            'categories' => ['First ' . $this->uniqueId, 'Second ' . $this->uniqueId],
            'attributes' => $attributeList
        ], asAdmin: true);

        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_CREATED);
        return $responseData['product_data'];
    }

    /**
     * Get names of products from list response
     *
     * @param array<mixed> $filter The list filter
     *
     * @return array<string> The product names
     */
    private function getProductNames(array $filter): array
    {
        $responseData = $this->sendRequest('POST', '/api/product/list', $filter);
        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_OK);
        return array_column($responseData['products_data'], 'name');
    }

    /**
     * Test create product response contains assigned categories and attributes
     *
     * @return void
     */
    public function testCreateProductResponseContainsRelations(): void
    {
        $product = $this->createProduct('Product A', ['Screen size' => '5']);

        // assert response
        $this->assertSame(['First ' . $this->uniqueId, 'Second ' . $this->uniqueId], $product['categories']);
        $this->assertSame(['Screen size: 5'], $product['attributes']);
    }

    /**
     * Test create product without categories
     *
     * @return void
     */
    public function testCreateProductWithoutCategories(): void
    {
        $this->sendRequest('POST', '/api/admin/product/create', [
            'name' => 'Product A',
            'description' => 'Testing product',
            'price' => '10',
            'price-currency' => 'EUR'
        ], asAdmin: true);

        // assert response
        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_BAD_REQUEST);
    }

    /**
     * Test list filter by attributes
     *
     * @return void
     */
    public function testListFilterByAttributes(): void
    {
        $this->createProduct('Product A', ['Color' => $this->uniqueId, 'Screen size' => $this->uniqueId]);
        $this->createProduct('Product B', ['Size' => $this->uniqueId]);

        // test same value of different attributes is not mixed in cache
        $this->assertSame(['Product A'], $this->getProductNames(['attributes' => ['Color' => $this->uniqueId]]));
        $this->assertSame(['Product B'], $this->getProductNames(['attributes' => ['Size' => $this->uniqueId]]));

        // test attribute name with space
        $this->assertSame(['Product A'], $this->getProductNames(['attributes' => ['Screen size' => $this->uniqueId]]));

        // test all attributes must match in data and pagination info
        $responseData = $this->sendRequest('POST', '/api/product/list', [
            'attributes' => ['Color' => $this->uniqueId, 'Size' => $this->uniqueId]
        ]);
        $this->assertSame([], $responseData['products_data']);
        $this->assertSame(0, $responseData['pagination_info']['total_items']);
    }

    /**
     * Test list pagination with multiple categories
     *
     * @return void
     */
    public function testListPaginationWithMultipleCategories(): void
    {
        $this->createProduct('Product A', []);
        $this->createProduct('Product B', []);
        $filter = ['categories' => ['First ' . $this->uniqueId, 'Second ' . $this->uniqueId], 'limit' => 1];

        // assert every product is returned only once
        $this->assertSame(['Product A'], $this->getProductNames($filter + ['page' => 1]));
        $this->assertSame(['Product B'], $this->getProductNames($filter + ['page' => 2]));
        $this->assertSame([], $this->getProductNames($filter + ['page' => 3]));
    }

    /**
     * Test list with invalid parameters
     *
     * @return void
     */
    public function testListWithInvalidParameters(): void
    {
        $invalidFilters = [['page' => 0], ['page' => 'x'], ['limit' => -1], ['sort' => 'id'], ['search' => []], ['attributes' => 'x'], ['categories' => [[]]]];
        foreach ($invalidFilters as $filter) {
            $this->sendRequest('POST', '/api/product/list', $filter);
            $this->assertResponseStatusCodeSame(JsonResponse::HTTP_BAD_REQUEST);
        }
    }

    /**
     * Test inactive product visibility
     *
     * @return void
     */
    public function testInactiveProductVisibility(): void
    {
        $product = $this->createProduct('Product A', []);
        $uri = '/api/product/get?id=' . $product['id'];
        $activeCount = $this->sendRequest('GET', '/api/product/stats')['data']['active'];

        // test active product is visible (from database and cache)
        $this->assertSame('success', $this->sendRequest('GET', $uri)['status']);
        $this->assertSame('success', $this->sendRequest('GET', $uri)['status']);

        // deactivate product
        $this->sendRequest('PATCH', '/api/admin/product/update/activity', ['product-id' => $product['id'], 'active' => 'false'], asAdmin: true);
        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_OK);

        // test product stats are updated
        $this->assertSame($activeCount - 1, $this->sendRequest('GET', '/api/product/stats')['data']['active']);

        // test product is visible only for admin
        $this->assertSame('success', $this->sendRequest('GET', $uri, asAdmin: true)['status']);
        $this->sendRequest('GET', $uri);
        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_NOT_FOUND);
    }

    /**
     * Test request with unsupported authorization scheme
     *
     * @return void
     */
    public function testRequestWithUnsupportedAuthorizationScheme(): void
    {
        $this->client->request('GET', '/', [], [], ['HTTP_AUTHORIZATION' => 'Basic abc']);

        // assert response
        $this->assertResponseStatusCodeSame(JsonResponse::HTTP_OK);
    }
}
