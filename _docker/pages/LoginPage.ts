import {Page, Locator} from '@playwright/test'


export class LoginPage {
    readonly page: Page
    readonly signInButton: Locator
    readonly emailInput: Locator
    readonly passwordInput: Locator
    readonly loginSubmitButton: Locator
    readonly userTitle: Locator
    readonly errorMessage: Locator



constructor(page:Page){
        this.page = page;
        this.signInButton = page.locator ('[data-test="nav-sign-in"]');
        this.emailInput = page.locator ('[data-test="email"]');
        this.passwordInput = page.locator ('[data-test="password"]');
        this.loginSubmitButton = page.locator ('[data-test="login-submit"]');
        this.userTitle = page.locator('[data-test="page-title"]')
        this.errorMessage  = page.locator('[data-test="login-error"]')
 }

// Open the sign-in form, submit credentials, and leave the result check to the test.
async signIn( username: string, password: string){
    await this.page.goto('');
    await this.signInButton.click()
    await this.emailInput.fill(username)
    await this.passwordInput.fill(password)
    await this.loginSubmitButton.click()

 }

}