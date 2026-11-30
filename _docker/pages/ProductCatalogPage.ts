import { Locator, Page } from '@playwright/test';

export class ProductCatalogPage {
  readonly page: Page;
  readonly searchInput: Locator;
  readonly searchButton: Locator;
  readonly searchTerm: Locator;
  readonly productCards: Locator;

  constructor(page: Page) {
    this.page = page;
    this.searchInput = page.locator('[data-test="search-query"]');
    this.searchButton = page.locator('[data-test="search-submit"]');
    this.searchTerm = page.locator('[data-test="search-term"]');
    // Product IDs vary, so match the stable "product-" prefix on each product link.
    this.productCards = page.locator('a[data-test^="product-"]');
  }

  async goto(): Promise<void> {
    await this.page.goto('/');
  }

  availableProducts(): Locator {
    // Exclude catalog cards marked out of stock before choosing a product.
    return this.productCards.filter({
      hasNot: this.page.locator('[data-test="out-of-stock"]'),
    });
  }

  async firstAvailableProductName(): Promise<string> {
    return (await this.availableProducts().first().locator('[data-test="product-name"]').innerText()).trim();
  }

  async searchFor(productName: string): Promise<void> {
    await this.searchInput.fill(productName);
    await this.searchButton.click();
  }

  async openProduct(productName: string): Promise<void> {
    await this.productCards.filter({ hasText: productName }).first().click();
  }

  async openFirstAvailableProduct(): Promise<void> {
    await this.availableProducts().first().click();
  }
}
