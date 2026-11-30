import { Locator, Page } from '@playwright/test';

// Selectors and the add-to-cart action used on a product's detail screen.
export class ProductDetailPage {
  readonly page: Page;
  readonly productName: Locator;
  readonly description: Locator;
  readonly unitPrice: Locator;
  readonly addToCartButton: Locator;
  readonly addToCartSuccessMessage: Locator;

  constructor(page: Page) {
    this.page = page;
    this.productName = page.locator('[data-test="product-name"]');
    this.description = page.locator('[data-test="product-description"]');
    this.unitPrice = page.locator('[data-test="unit-price"]');
    this.addToCartButton = page.locator('[data-test="add-to-cart"]');
    // The UI shows this toast after adding the product to the cart.
    this.addToCartSuccessMessage = page.locator('.toast-success');
  }

  async addToCart(): Promise<void> {
    await this.addToCartButton.click();
  }
}
