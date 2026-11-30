import { Locator, Page } from '@playwright/test';

// Keep login-page selectors and common form actions in one place for the tests.
export class LoginPage {
  readonly page: Page;
  readonly signInButton: Locator;
  readonly emailInput: Locator;
  readonly passwordInput: Locator;
  readonly invalidEmailInput: Locator;
  readonly invalidPasswordInput: Locator;
  readonly loginSubmitButton: Locator;
  readonly userTitle: Locator;
  readonly errorMessage: Locator;
  readonly emailError: Locator;
  readonly passwordError: Locator;

  constructor(page: Page) {
    this.page = page;
    this.signInButton = page.locator('[data-test="nav-sign-in"]');
    this.emailInput = page.locator('[data-test="email"]');
    this.passwordInput = page.locator('[data-test="password"]');
    // These target fields after the UI marks them invalid during form validation.
    this.invalidEmailInput = page.locator('[data-test="email"][aria-invalid="true"]');
    this.invalidPasswordInput = page.locator('[data-test="password"][aria-invalid="true"]');
    this.loginSubmitButton = page.locator('[data-test="login-submit"]');
    this.userTitle = page.locator('[data-test="page-title"]');
    this.errorMessage = page.locator('[data-test="login-error"]');
    this.emailError = page.locator('[data-test="email-error"]');
    this.passwordError = page.locator('[data-test="password-error"]');
  }

  async open(): Promise<void> {
    await this.page.goto('/');
    await this.signInButton.click();
  }

  async signIn(username: string, password: string): Promise<void> {
    await this.open();
    await this.emailInput.fill(username);
    await this.passwordInput.fill(password);
    await this.loginSubmitButton.click();
  }

  async submitEmptyCredentials(): Promise<void> {
    await this.open();
    await this.loginSubmitButton.click();
  }

  async submitCredentials(email: string, password: string): Promise<void> {
    await this.open();
    await this.emailInput.fill(email);
    await this.passwordInput.fill(password);
    await this.loginSubmitButton.click();
  }
}