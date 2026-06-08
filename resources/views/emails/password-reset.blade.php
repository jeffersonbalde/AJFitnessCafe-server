<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta http-equiv="x-ua-compatible" content="ie=edge" />
    <title>Password reset</title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <style>
      body {
        margin: 0;
        padding: 0;
        background-color: #f3f4f6;
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto,
          Helvetica, Arial, sans-serif;
        color: #111827;
      }
      .wrapper {
        width: 100%;
        background-color: #f3f4f6;
        padding: 24px 0;
      }
      .container {
        max-width: 480px;
        margin: 0 auto;
        background-color: #ffffff;
        border-radius: 8px;
        box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
        overflow: hidden;
      }
      .header {
        padding: 20px 24px;
        border-bottom: 1px solid #e5e7eb;
        display: flex;
        align-items: center;
        gap: 10px;
      }
      .header-logo {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        object-fit: cover;
      }
      .brand-name {
        font-weight: 600;
        font-size: 15px;
        color: #111827;
      }
      .body {
        padding: 24px;
      }
      .greeting {
        font-size: 16px;
        font-weight: 600;
        margin-bottom: 12px;
      }
      .paragraph {
        font-size: 14px;
        line-height: 1.6;
        margin: 0 0 12px;
        color: #374151;
      }
      .button-wrapper {
        margin: 24px 0;
        text-align: center;
      }
      .button {
        display: inline-block;
        padding: 10px 22px;
        border-radius: 9999px;
        background-color: #15803d;
        color: #ffffff !important;
        font-size: 14px;
        font-weight: 600;
        text-decoration: none;
      }
      .button:hover {
        background-color: #166534;
      }
      .footer {
        padding: 16px 24px 20px;
        border-top: 1px solid #e5e7eb;
        font-size: 12px;
        color: #6b7280;
        text-align: left;
      }
      .muted {
        color: #9ca3af;
      }
    </style>
  </head>
  <body>
    <div class="wrapper">
      <div class="container">
        <div class="header">
          <div>
            <div class="brand-name">AJ Fitness Cafe</div>
            <div class="muted" style="font-size: 12px">
              Fresh juices, smoothies, and cafe drinks
            </div>
          </div>
        </div>
        <div class="body">
          <div class="greeting">Hello,</div>
          <p class="paragraph">
            We received a request to reset the password for your AJ Fitness Cafe
            account ({{ $email }}).
          </p>
          <p class="paragraph">
            If you made this request, click the button below to choose a new
            password.
          </p>
          <div class="button-wrapper">
            <a href="{{ $url }}" class="button">Reset password</a>
          </div>
          <p class="paragraph">
            This password reset link will expire in 60 minutes. For your
            security, please do not forward this email to anyone.
          </p>
          <p class="paragraph">
            If you did not request a password reset, you can safely ignore this
            email and your current password will continue to work.
          </p>
          <p class="paragraph">
            Regards,<br />
            AJ Fitness Cafe
          </p>
        </div>
        <div class="footer">
          This email was sent by AJ Fitness Cafe. If you did not expect this
          message, you can simply delete it.
        </div>
      </div>
    </div>
  </body>
</html>

