import { expect, test } from '@playwright/test';
import { CheckoutPage } from '../_docker/pages/CheckoutPage';
import { ProductCatalogPage } from '../_docker/pages/ProductCatalogPage';
import { ProductDetailPage } from '../_docker/pages/ProductDetailPage';
import checkoutScenarios from '../test-data/checkoutScenarios.json';

test.describe('Checkout', () => {
  // Each entry in checkoutScenarios.json provides guest details, address data, and a payment method.
  for (const scenario of checkoutScenarios) {
    test(`completes ${scenario.name} and places the order`, async ({ page }) => {
      const catalog = new ProductCatalogPage(page);
      const productDetails = new ProductDetailPage(page);
      const checkout = new CheckoutPage(page);

      await catalog.goto();
      const productName = await catalog.firstAvailableProductName();
      await catalog.openFirstAvailableProduct();
      await expect(productDetails.productName).toHaveText(productName);
      await expect(productDetails.addToCartButton).toBeEnabled();
      await productDetails.addToCart();
      await expect(productDetails.addToCartSuccessMessage)
        .toContainText('Product added to shopping cart.');

      await checkout.openCart();
      await expect(checkout.cartProductTitle).toContainText(productName);
      await expect(checkout.cartTotal).toBeVisible();
      await checkout.continueAsGuest(
        scenario.guest.email,
        scenario.guest.firstName,
        scenario.guest.lastName
      );

      await expect(checkout.country).toBeVisible();
      await expect(checkout.proceedFromAddressButton).toBeDisabled();
      // Use fixed address data to keep the test predictable.
      await page.route('**/postcode-lookup**', route => route.fulfill({
        status: scenario.postcodeLookup.status,
        contentType: scenario.postcodeLookup.contentType,
        body: JSON.stringify(scenario.postcodeLookup.body),
      }));
      await checkout.fillAddress({
        country: scenario.postcodeLookup.body.country,
        postalCode: scenario.postcodeLookup.body.postcode,
        houseNumber: scenario.postcodeLookup.body.house_number,
      });

      await expect(checkout.street).toHaveValue(scenario.postcodeLookup.body.street);
      await expect(checkout.city).toHaveValue(scenario.postcodeLookup.body.city);
      await expect(checkout.state).toHaveValue(scenario.postcodeLookup.body.state);
      await expect(checkout.proceedFromAddressButton).toBeEnabled();
      await checkout.continueToPayment();
      await expect(checkout.paymentMethod).toBeVisible();
      await checkout.selectPaymentMethod(scenario.paymentMethod);
      await expect(checkout.finishButton).toBeEnabled();

      // First click validates the selected payment method.
      await checkout.finishButton.click();
      await expect(checkout.paymentSuccessMessage).toHaveText('Payment was successful');

      // Confirm the validated payment to create the order.
      await checkout.finishButton.click();
      await expect(checkout.orderConfirmation).toBeVisible();
      await expect(checkout.orderConfirmation).toContainText(/invoice number is INV-\d+\./);
    });
  }
});
