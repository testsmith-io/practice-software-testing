import { expect, test } from '@playwright/test';
import { LoginPage } from '../_docker/pages/LoginPage';
import { loginUsers } from '../test-data/loginUsers';

test.describe('Login Feature', () => {
  // Run the same login check for each account and expected result in the test data.
  for (const user of loginUsers) {
    test(`Login: ${user.name}`, async ({ page }) => {
      const loginPage = new LoginPage(page);
      await loginPage.signIn(user.username, user.password);

      if (user.isValid) {
        // Customers and admins should land on their own expected page.
        await expect(loginPage.userTitle)
          .toHaveText(user.expectedTitle, { timeout: 15000 });
      } else {
        // Bad credentials should show an authentication error, not a validation error.
        await expect(loginPage.errorMessage).toContainText('Invalid email or password', { timeout: 15000 });
      }
    });
  }

  test('shows required field validation for empty credentials', async ({ page }) => {
    const loginPage = new LoginPage(page);
    await loginPage.submitEmptyCredentials();

    // Both required fields should be marked invalid when the form is submitted empty.
    await expect(loginPage.emailError).toBeVisible();
    await expect(loginPage.passwordError).toBeVisible();
    await expect(loginPage.invalidEmailInput).toBeVisible();
    await expect(loginPage.invalidPasswordInput).toBeVisible();
  });

  test('rejects malformed email and a password below the minimum length', async ({ page }) => {
    const loginPage = new LoginPage(page);
    // Two characters is below the UI's three-character password minimum.
    await loginPage.submitCredentials('not-an-email', 'ab');

    await expect(loginPage.emailError).toBeVisible();
    await expect(loginPage.passwordError).toBeVisible();
    await expect(loginPage.errorMessage).toBeHidden();
  });
});