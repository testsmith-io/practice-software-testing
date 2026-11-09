import {test, expect} from '@playwright/test';
import { LoginPage } from '../_docker/pages/LoginPage';
import { loginUsers } from '../test-data/loginUsers';

test.describe('Login Feature', () => {
  // Register one isolated Playwright test for each set of credentials.
  for (const user of loginUsers) {
    test(`Login: ${user.name}`, async ({ page }) => {
      const loginPage = new LoginPage(page);
      await loginPage.signIn(user.username, user.password);

      if (user.isValid) {
        // Regular users land on their account; admins land on the dashboard.
        const expectedTitle = user.username === 'admin@practicesoftwaretesting.com'
        ? 'Sales over the years'
        : 'My account';
        await expect(loginPage.userTitle)
          .toContainText(expectedTitle, { timeout: 15000 });
      } else {
        await expect(loginPage.errorMessage).toBeVisible({ timeout: 15000 });
      }
      console.log('URL after login:', page.url());
    });
  }
});