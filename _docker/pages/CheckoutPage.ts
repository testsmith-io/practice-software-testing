import { Locator, Page } from '@playwright/test';

export type CheckoutAddress = {
  country: string;
  postalCode: string;
  houseNumber: string;
};

// Locators and actions for the cart, guest details, address, and payment steps.
export class CheckoutPage {
  readonly page: Page;
  readonly cartLink: Locator;
  readonly cartProductTitle: Locator;
  readonly cartTotal: Locator;
  readonly proceedFromCartButton: Locator;
  readonly guestTab: Locator;
  readonly guestEmail: Locator;
  readonly guestFirstName: Locator;
  readonly guestLastName: Locator;
  readonly guestSubmitButton: Locator;
  readonly proceedAsGuestButton: Locator;
  readonly country: Locator;
  readonly postalCode: Locator;
  readonly houseNumber: Locator;
  readonly street: Locator;
  readonly city: Locator;
  readonly state: Locator;
  readonly proceedFromAddressButton: Locator;
  readonly paymentMethod: Locator;
  readonly finishButton: Locator;
  readonly paymentSuccessMessage: Locator;
  readonly orderConfirmation: Locator;

  constructor(page: Page) {
    this.page = page;
    this.cartLink = page.locator('[data-test="nav-cart"]');
    this.cartProductTitle = page.locator('[data-test="product-title"]');
    this.cartTotal = page.locator('[data-test="cart-total"]');
    this.proceedFromCartButton = page.locator('[data-test="proceed-1"]');
    this.guestTab = page.locator('a[href="#guest-tab"]');
    this.guestEmail = page.locator('[data-test="guest-email"]');
    this.guestFirstName = page.locator('[data-test="guest-first-name"]');
    this.guestLastName = page.locator('[data-test="guest-last-name"]');
    this.guestSubmitButton = page.locator('[data-test="guest-submit"]');
    this.proceedAsGuestButton = page.locator('[data-test="proceed-2-guest"]');
    this.country = page.locator('[data-test="country"]');
    this.postalCode = page.locator('[data-test="postal_code"]');
    this.houseNumber = page.locator('[data-test="house_number"]');
    this.street = page.locator('[data-test="street"]');
    this.city = page.locator('[data-test="city"]');
    this.state = page.locator('[data-test="state"]');
    this.proceedFromAddressButton = page.locator('[data-test="proceed-3"]');
    this.paymentMethod = page.locator('[data-test="payment-method"]');
    this.finishButton = page.locator('[data-test="finish"]');
    this.paymentSuccessMessage = page.locator('[data-test="payment-success-message"]');
    this.orderConfirmation = page.locator('#order-confirmation');
  }

  async openCart(): Promise<void> {
    await this.cartLink.click();
  }

  async continueAsGuest(email: string, firstName: string, lastName: string): Promise<void> {
    await this.proceedFromCartButton.click();
    await this.guestTab.click();
    await this.guestEmail.fill(email);
    await this.guestFirstName.fill(firstName);
    await this.guestLastName.fill(lastName);
    await this.guestSubmitButton.click();
    await this.proceedAsGuestButton.click();
  }

  async fillAddress(address: CheckoutAddress): Promise<void> {
    // Entering these values fills the street, city, and state fields.
    await this.country.selectOption(address.country);
    await this.postalCode.fill(address.postalCode);
    await this.houseNumber.fill(address.houseNumber);
  }

  async continueToPayment(): Promise<void> {
    await this.proceedFromAddressButton.click();
  }

  async selectPaymentMethod(method: string): Promise<void> {
    await this.paymentMethod.selectOption(method);
  }
}
