import { expect, test } from '@playwright/test';
import { ProductCatalogPage } from '../_docker/pages/ProductCatalogPage';
import { ProductDetailPage } from '../_docker/pages/ProductDetailPage';

test.describe('Product catalog', () => {
  test('searches for a product and opens its details', async ({ page }) => {
    const catalog = new ProductCatalogPage(page);
    const productDetails = new ProductDetailPage(page);
    await catalog.goto();

    // Use an in-stock product already in the catalog as the search term.
    const productName = await catalog.firstAvailableProductName();
    await catalog.searchFor(productName);

    // Confirm search results contain the product, then open its detail page.
    await expect(catalog.searchTerm).toHaveText(productName);
    await expect(catalog.productCards.filter({ hasText: productName }).first()).toBeVisible();
    await catalog.openProduct(productName);

    await expect(productDetails.productName).toHaveText(productName);
    await expect(productDetails.description).toBeVisible();
    await expect(productDetails.unitPrice).toBeVisible();
  });
});
