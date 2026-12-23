<?php

namespace App\Support;

use Illuminate\Http\Request;

// The rules for a person's own details (name, email), written once: the Profile page, "Complete your
// profile" and sign up all use them, so the three can never disagree about what a name may hold.
// The Users page (an admin typing for someone else) keeps its own looser rules on purpose.
class ProfileRules
{
    // A name starts with a letter and then holds letters, marks (accents), spaces, dots, apostrophes and
    // hyphens: "Ma. Cristina", "O'Brien", "De la Cruz", "Muñoz". No digits, no emoji, no "<script>".
    public const NAME_PATTERN = "/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'’-]*$/u";

    public const NAME_MAX = 100;

    public const EMAIL_MAX = 255;

    public static function name(): array
    {
        return ['required', 'string', 'max:' . self::NAME_MAX, 'regex:' . self::NAME_PATTERN];
    }

    // email:rfc checks the address's shape only: a DNS lookup would make every save wait on the network.
    public static function email(): array
    {
        return ['required', 'string', 'email:rfc', 'max:' . self::EMAIL_MAX];
    }

    // Cleans what the person typed BEFORE it is validated: spaces trimmed and collapsed ("Ana   Maria " is
    // "Ana Maria"), the email in lowercase (an upper case letter is not a mistake worth refusing).
    public static function tidy(Request $request, bool $withEmail = false): void
    {
        $clean = [];

        foreach (['first_name', 'last_name'] as $key) {
            if (is_string($request->input($key))) {
                $clean[$key] = trim((string) preg_replace('/\s+/u', ' ', $request->input($key)));
            }
        }

        if ($withEmail && is_string($request->input('email'))) {
            $clean['email'] = mb_strtolower(trim($request->input('email')));
        }

        $request->merge($clean);
    }

    public static function messages(): array
    {
        return [
            'first_name.required' => __('Enter your first name.'),
            'first_name.regex' => __('The first name can only have letters, spaces, dots, apostrophes and hyphens.'),
            'first_name.max' => __('The first name is too long (:max characters at most).'),
            'last_name.required' => __('Enter your last name.'),
            'last_name.regex' => __('The last name can only have letters, spaces, dots, apostrophes and hyphens.'),
            'last_name.max' => __('The last name is too long (:max characters at most).'),
            'email.required' => __('Enter your email address.'),
            'email.email' => __('Enter a valid email address, like name@example.com.'),
            'email.max' => __('The email address is too long (:max characters at most).'),
            'email.unique' => __('That email address already belongs to another account.'),
        ];
    }
}
