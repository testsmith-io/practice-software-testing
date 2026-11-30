type LoginUser = {
  name: string;
  username: string;
  password: string;
} & (
  | { isValid: true; expectedTitle: string }
  | { isValid: false }
);

export const loginUsers: LoginUser[] = [
  {
    name: 'User: Jane - valid',
    username: 'customer@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
    expectedTitle: 'My account',
  },
  {
    name: 'User: Jack - valid',
    username: 'customer2@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
    expectedTitle: 'My account',
  },
  {
    name: 'User: Bob - valid',
    username: 'customer3@practicesoftwaretesting.com',
    password: 'pass123',
    isValid: true,
    expectedTitle: 'My account',
  },
  {
    name: 'Admin - valid',
    username: 'admin@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
    expectedTitle: 'Sales over the years',
  },
  {
    name: 'User - invalid',
    username: 'customer@practicesoftwaretesting.com',
    password: '123445',
    isValid: false,
  }
];
