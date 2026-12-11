<x-mail::message>
# {{ __('Confirm your membership') }}

{{ __('Hello :name,', ['name' => $name]) }}

{{ __('Use the button or the code below to show that you can read this email. The link expires soon and can only be used once.') }}

<x-mail::button :url="$url">
{{ __('Continue') }}
</x-mail::button>

{{ __('Or enter this code: :code', ['code' => $code]) }}

{{ __('If you were not expecting this message, you can ignore it.') }}

{{ __('Thanks') }},<br>
{{ config('app.name') }}
</x-mail::message>
