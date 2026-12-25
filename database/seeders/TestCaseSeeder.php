<?php

namespace Database\Seeders;

use App\Models\Component;
use App\Models\TestCase;
use Illuminate\Database\Seeder;

class TestCaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $casesByRoute = [
            '/login' => [
                [
                    'title' => 'Log in with valid email and password',
                    'steps' => [
                        'Navigate to /login.',
                        'Enter a registered email address and the matching password.',
                        'Click the Sign In button.',
                    ],
                    'expected_result' => 'User is authenticated and redirected to /dashboard.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Reject login with invalid password',
                    'steps' => [
                        'Navigate to /login.',
                        'Enter a registered email address and an incorrect password.',
                        'Click the Sign In button.',
                    ],
                    'expected_result' => 'An invalid credentials error message is displayed and the user remains on /login.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Validate required email and password fields',
                    'steps' => [
                        'Navigate to /login.',
                        'Leave both email and password fields empty.',
                        'Click the Sign In button.',
                    ],
                    'expected_result' => 'Inline validation messages appear under both email and password fields.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Toggle password visibility',
                    'steps' => [
                        'Navigate to /login.',
                        'Type a password into the password field.',
                        'Click the show/hide password eye icon.',
                    ],
                    'expected_result' => 'The password switches between masked dots and plain text.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Lock account after 5 consecutive failed attempts',
                    'steps' => [
                        'Navigate to /login.',
                        'Submit an incorrect password 5 times in a row for the same email.',
                        'Attempt a 6th login with the correct password.',
                    ],
                    'expected_result' => 'A temporary rate-limit message is shown asking the user to try again later.',
                    'status' => 'rejected',
                ],
            ],
            '/register' => [
                [
                    'title' => 'Register a new account with valid details',
                    'steps' => [
                        'Navigate to /register.',
                        'Fill in name, a unique email address, password, and password confirmation.',
                        'Click Create Account.',
                    ],
                    'expected_result' => 'Account is created, session is started, and user is redirected to /dashboard.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Prevent registration with an already-used email',
                    'steps' => [
                        'Navigate to /register.',
                        'Enter an email address that already belongs to an existing user.',
                        'Submit the registration form.',
                    ],
                    'expected_result' => 'A validation error states that the email has already been taken.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Require matching password confirmation',
                    'steps' => [
                        'Navigate to /register.',
                        'Enter different values in Password and Confirm Password.',
                        'Click Create Account.',
                    ],
                    'expected_result' => 'Form submission is blocked and a password mismatch error is shown.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Enforce minimum password length of 8 characters',
                    'steps' => [
                        'Navigate to /register.',
                        'Enter a 5-character password in both password fields.',
                        'Click Create Account.',
                    ],
                    'expected_result' => 'Validation fails with a message requiring at least 8 characters.',
                    'status' => 'rejected',
                ],
            ],
            '/dashboard' => [
                [
                    'title' => 'Display summary metric cards on load',
                    'steps' => [
                        'Log in as an authenticated user.',
                        'Navigate to /dashboard.',
                        'Wait for initial API requests to finish.',
                    ],
                    'expected_result' => 'Total components, test cases, and recent test run stats render accurately.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Redirect unauthenticated visitor to login',
                    'steps' => [
                        'Clear browser cookies and local storage.',
                        'Navigate directly to /dashboard.',
                    ],
                    'expected_result' => 'User is redirected to /login.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Navigate to component list from sidebar',
                    'steps' => [
                        'Open /dashboard.',
                        'Click Components in the left sidebar.',
                    ],
                    'expected_result' => 'The app navigates to /components and highlights the active sidebar item.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Collapse sidebar on mobile viewport',
                    'steps' => [
                        'Resize the browser viewport to 375px width.',
                        'Open /dashboard and click the sidebar trigger button.',
                    ],
                    'expected_result' => 'The navigation drawer opens cleanly over the page content.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Show empty state when no recent runs exist',
                    'steps' => [
                        'Open /dashboard with a fresh database containing zero test runs.',
                    ],
                    'expected_result' => 'An empty state card prompts the user to start their first test run.',
                    'status' => 'rejected',
                ],
            ],
            '/checkout' => [
                [
                    'title' => 'Complete checkout with valid shipping and card details',
                    'steps' => [
                        'Add an item to the cart and navigate to /checkout.',
                        'Fill in shipping address and valid test card details.',
                        'Click Place Order.',
                    ],
                    'expected_result' => 'Order is created and the order confirmation screen is shown.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Apply a valid percentage discount promo code',
                    'steps' => [
                        'Navigate to /checkout with at least one item in the cart.',
                        'Enter promo code SAVE10 and click Apply.',
                    ],
                    'expected_result' => 'Order total decreases by 10% and a discount line item appears.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Reject expired or unknown promo code',
                    'steps' => [
                        'Navigate to /checkout.',
                        'Enter promo code EXPIRED99 and click Apply.',
                    ],
                    'expected_result' => 'An error message indicates the promo code is invalid and total remains unchanged.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Handle declined credit card gracefully',
                    'steps' => [
                        'Navigate to /checkout.',
                        'Enter a test card number that simulates a decline.',
                        'Click Place Order.',
                    ],
                    'expected_result' => 'A payment declined alert is shown without clearing the shipping form.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Update item quantity and recalculate tax',
                    'steps' => [
                        'Navigate to /checkout.',
                        'Increase the quantity of the first cart item from 1 to 2.',
                    ],
                    'expected_result' => 'Subtotal, tax, and grand total recalculate immediately.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Block checkout when cart is empty',
                    'steps' => [
                        'Remove all items from the cart.',
                        'Navigate directly to /checkout.',
                    ],
                    'expected_result' => 'Place Order button is disabled and a link back to the catalog is displayed.',
                    'status' => 'rejected',
                ],
            ],
            '/profile' => [
                [
                    'title' => 'Update display name and save changes',
                    'steps' => [
                        'Navigate to /profile.',
                        'Change the display name input to a new value.',
                        'Click Save Changes.',
                    ],
                    'expected_result' => 'A success toast appears and the updated name persists after a page reload.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Change password with valid current password',
                    'steps' => [
                        'Navigate to /profile.',
                        'Enter the current password, a new password, and confirmation.',
                        'Click Update Password.',
                    ],
                    'expected_result' => 'Password is updated and a confirmation toast is displayed.',
                    'status' => 'approved',
                ],
                [
                    'title' => 'Upload profile avatar image under 2 MB',
                    'steps' => [
                        'Navigate to /profile.',
                        'Select a valid PNG image under 2 MB via the avatar uploader.',
                        'Click Save Changes.',
                    ],
                    'expected_result' => 'The new avatar preview renders and is saved to the user profile.',
                    'status' => 'draft',
                ],
                [
                    'title' => 'Reject invalid email format on profile update',
                    'steps' => [
                        'Navigate to /profile.',
                        'Replace the email field with "not-an-email".',
                        'Click Save Changes.',
                    ],
                    'expected_result' => 'A 422 validation error highlights the email field and prevents saving.',
                    'status' => 'rejected',
                ],
            ],
        ];

        Component::all()->each(function (Component $component) use ($casesByRoute): void {
            $cases = $casesByRoute[$component->route] ?? null;

            if ($cases !== null) {
                foreach ($cases as $caseData) {
                    TestCase::factory()
                        ->for($component)
                        ->create($caseData);
                }

                return;
            }

            TestCase::factory()
                ->count(fake()->numberBetween(3, 6))
                ->for($component)
                ->create();
        });
    }
}
