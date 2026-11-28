<p>Hello {{ $name }},</p>
<p>An account was created for you on {{ $brandName }}. Choose a password to sign in. The link works once and expires in {{ $hours }} hours.</p>
@include('shared::mail.button', ['url' => $url, 'label' => 'Set your password'])
