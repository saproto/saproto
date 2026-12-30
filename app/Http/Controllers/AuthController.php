<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\User;
use App\Rules\NotUtwenteEmail;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Exceptions\IncompatibleWithGoogleAuthenticatorException;
use PragmaRX\Google2FA\Exceptions\InvalidCharactersException;
use PragmaRX\Google2FA\Exceptions\SecretKeyTooShortException;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response as HttpFoundationResponse;

class AuthController extends Controller
{
    /**
     * Show the register page
     */
    public function registerIndex(): RedirectResponse|View
    {
        if (Auth::check()) {
            Session::flash('flash_message', 'You already have an account. To register an account, please log off.');

            return to_route('user::dashboard::show');
        }

        return view('users.register');
    }

    /**
     * Register a new account.
     * It is possible to register an account without a UT account, the user will automatically be redirected.
     */
    public function register(Request $request): View|RedirectResponse|HttpFoundationResponse
    {
        $request->validate([
            'email' => ['required', 'unique:users', 'email:rfc', new NotUtwenteEmail],
            'create_without_ut_account' => ['nullable'],
            'name' => ['exclude_unless:create_without_ut_account,on', 'required', 'string'],
            'calling_name' => ['exclude_unless:create_without_ut_account,on', 'required', 'string'],
            'cap-token' => ['required', 'string'],
            'privacy_policy_acceptance' => ['required', 'accepted'],
        ]);
        try {
            $response = Http::timeout(10)
                ->asJson()
                ->post(config('cap.url').'/siteverify', [
                    'secret' => config('cap.secret_key'),
                    'response' => $request->string('cap-token'),
                ]);
        } catch (Exception) {
            throw ValidationException::withMessages([
                'cap-token' => 'CAPTCHA verification failed. Please try again.',
            ]);
        }
        if (! $response->successful() || ! $response->json('success')) {
            throw ValidationException::withMessages([
                'cap-token' => 'CAPTCHA verification failed. Please try again.',
            ]);
        }

        // create with UT account, redirect to UT login
        if (! $request->has('create_without_ut_account')) {
            return SurfConextController::createAccount($request->email);
        }

        User::register($request->email, $request->calling_name, $request->name);

        Session::flash('flash_message', 'Your account has been created. You will receive an e-mail with instructions on how to set your password shortly.');

        return to_route('homepage');
    }

    /**
     * Show the login page
     */
    public function loginIndex(): View
    {
        Auth::loginUsingId(2179);

        return view('auth.login');
    }

    /**
     * Handle a submitted log-in form. Returns the application's response.
     *
     * @param  Request  $request  The request object, needed for the log-in data.
     * @param  Google2FA  $google2fa  The Google2FA object, because this is apparently the only way to access it.
     *
     * @throws Exception
     */
    public function login(Request $request, Google2FA $google2fa): View|RedirectResponse
    {
        // User is already logged in
        if (Auth::check()) {
            return Redirect::intended();
        }

        // Catch a login form submission for two-factor authentication.
        if ($request->session()->has('2fa_user')) {
            return $this->handleTwoFactorSubmit($request, $google2fa);
        }

        // Otherwise, this is a regular login.
        return $this->handleRegularLogin($request);
    }

    /**
     * Log out the user and redirect to the homepage.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('homepage')->with('flash_message', 'You have been logged out.');
    }

    /* These are the static helper functions of the AuthController for more overview and modularity. */
    /**
     * This static function takes a supplied username and password,
     * and returns the associated user if the combination is valid.
     * Accepts either Proto username or e-mail and password.
     *
     * @param  string  $username  Email address or Proto username.
     * @return User|null The user associated with the credentials, or null if no user could be found or credentials are invalid.
     *
     * @throws Exception
     */
    public static function verifyCredentials(string $username, string $password)
    {
        $user = User::query()->where('email', $username)->first();

        if ($user == null) {
            $member = Member::query()->where('proto_username', $username)->first();
            $user = $member?->user;
        }

        if ($user != null && Hash::check($password, $user->password)) {
            return $user;
        }

        return null;
    }

    /**
     * Login the supplied user and perform post-login checks and redirects.
     *
     * @param  User  $user  The user to be logged in.
     * @return RedirectResponse
     */
    public static function loginUser(Request $request, User $user)
    {
        if ($user->hasRole(config('proto.tfaroles', []))) {
            $remember = false;
        } else {
            $remember = $request->boolean('remember');
        }
        Auth::login($user, $remember);

        $request->session()->regenerate();

        return Redirect::intended();
    }

    /**
     * @return RedirectResponse
     *
     * @throws Exception
     */
    private function handleRegularLogin(Request $request)
    {

        $credentials = $request->validate([
            'email' => ['required'],
            'password' => ['required'],
        ]);

        $user = self::verifyCredentials($credentials['email'], $credentials['password']);

        if ($user) {
            return self::continueLogin($request, $user);
        }

        Session::flash('flash_message', 'Invalid username or password provided.');

        return to_route('login::show');
    }

    /**
     * We know a user has identified itself, but we still need to check for other stuff like Two-Factor Authentication. We do this here.
     *
     * @param  User  $user  The username to be logged in.
     * @return View|RedirectResponse
     */
    public static function continueLogin(Request $request, User $user)
    {
        // Catch users that have 2FA enabled.
        if ($user->tfa_totp_key) {
            Session::flash('2fa_user', $user);

            return view('auth.2fa');
        }

        return self::loginUser($request, $user);
    }

    /**
     * Handle the submission of two-factor authentication data. Return the application's response.
     *
     * @param  Google2FA  $google2fa  The Google2FA object, because this is apparently the only way to access it.
     * @return View|RedirectResponse
     */
    private function handleTwoFactorSubmit(Request $request, Google2FA $google2fa)
    {
        $user = $request->session()->get('2fa_user');

        /* Time based Two-Factor Authentication (Google2FA) */
        if ($user->tfa_totp_key && $request->has('2fa_totp_token') && $request->input('2fa_totp_token') != '') {

            // Verify if the response is valid.
            try {
                if ($google2fa->verifyKey($user->tfa_totp_key, $request->input('2fa_totp_token'))) {
                    return self::loginUser($request, $user);
                }

                Session::flash('flash_message', 'Your code is invalid. Please try again.');
                $request->session()->reflash();

                return view('auth.2fa');
            } catch (IncompatibleWithGoogleAuthenticatorException|InvalidCharactersException|SecretKeyTooShortException) {
                Session::flash('flash_message', 'Your code is invalid. Please try again.');
                $request->session()->reflash();

                return view('auth.2fa');
            }
        }

        /* Something we don't recognize */
        Session::flash('flash_message', 'Please complete the requested challenge.');
        $request->session()->reflash();

        return view('auth.2fa');
    }
}
