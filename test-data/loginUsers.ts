// Each entry is a separate login scenario; isValid selects the expected outcome.
export const loginUsers = [

    {
    name: 'User: Jane - valid',
    username: 'customer@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
  },
   {
    name: 'User: Jack - valid',
    username: 'customer2@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
  },
   {
    name: 'User: Bob - valid',
    username: 'customer3@practicesoftwaretesting.com',
    password: 'pass123',
    isValid: true,
  },
   {
    name: 'Admin - valid',
    username: 'admin@practicesoftwaretesting.com',
    password: 'welcome01',
    isValid: true,
  },
   {
    name: 'User - invalid',
    username: 'customer@practicesoftwaretesting.com',
    password: '123445',
    isValid: false,
  }
];
