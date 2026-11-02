@extends('layouts.master')
@section('content')

@include("frontend.partials.breadcrumb")

<section class="pages-wrapper pb-110">
  <div class="container">
    <div class="row">
      <div class="col-lg-8 mx-auto">
        <div class="linear-bg p-4 rounded">
          <div class="section-title text-center mb-5">
            <h3 class="mt-0 mb-3">{{@$banner->title}}</h3>
            <p>{{@$banner->description}}</p>
          </div>

          <div class="legal-content">
            <p><strong>Last updated:</strong> October 2026</p>

            <h4>1. Agreement to Terms</h4>
            <p>By accessing or using GrowthBoost by Replenish Tech ("GrowthBoost," "we," "us," or "our") at https://thegrowthboost.com.ng, you agree to be bound by these Terms of Service. If you do not agree, you may not use the platform.</p>

            <h4>2. Services Provided</h4>
            <p>GrowthBoost is a multi-tenant SaaS platform that provides:</p>
            <ul>
              <li>Business store creation and subscription management.</li>
              <li>WhatsApp Business Cloud API integration via WhatsApp Embedded Signup v4.</li>
              <li>Facebook Login and social account authentication.</li>
              <li>AI-assisted message drafting and conversation management.</li>
              <li>Content publishing and social media synchronization.</li>
            </ul>

            <h4>3. User Accounts and Registration</h4>
            <ul>
              <li>You must provide accurate, current, and complete information during registration.</li>
              <li>You may register via email, phone, or Facebook Login.</li>
              <li>You are responsible for maintaining the confidentiality of your account credentials.</li>
              <li>Each tenant is responsible for their own WhatsApp Business account connections and phone numbers.</li>
            </ul>

            <h4>4. WhatsApp Business API Usage</h4>
            <ul>
              <li>WhatsApp integration is provided through Meta's WhatsApp Business Cloud API.</li>
              <li>You are responsible for compliance with WhatsApp Business Policy and Meta's terms.</li>
              <li>You may not send unsolicited messages or use the platform for spam.</li>
              <li>Message templates must be approved by Meta before use.</li>
            </ul>

            <h4>5. AI-Assisted Features</h4>
            <ul>
              <li>AI-generated message drafts are suggestions only and require human approval before sending.</li>
              <li>We do not guarantee the accuracy or suitability of AI-generated content.</li>
              <li>You may disable AI features at any time in your settings.</li>
            </ul>

            <h4>6. Subscription and Billing</h4>
            <ul>
              <li>Plans are billed according to the pricing displayed on the Site.</li>
              <li>Subscriptions renew automatically unless cancelled.</li>
              <li>You may cancel your subscription at any time; access continues until the end of the billing period.</li>
              <li>Refunds are provided at our discretion in accordance with applicable law.</li>
            </ul>

            <h4>7. Data and Privacy</h4>
            <p>Your use of GrowthBoost is also governed by our Privacy Policy at https://thegrowthboost.com.ng/privacy-policy and our Data Deletion procedures at https://thegrowthboost.com.ng/datadeletion.</p>

            <h4>8. Termination</h4>
            <p>We may suspend or terminate your account for violation of these Terms, non-payment, or illegal activity. Upon termination, your data will be handled per our Privacy Policy.</p>

            <h4>9. Limitation of Liability</h4>
            <p>GrowthBoost is provided "as is" without warranties. We are not liable for indirect, incidental, or consequential damages arising from your use of the platform, including WhatsApp message delivery failures or AI-generated content errors.</p>

            <h4>10. Indemnification</h4>
            <p>You agree to indemnify GrowthBoost and its affiliates against claims arising from your use of the platform, violation of these Terms, or infringement of third-party rights.</p>

            <h4>11. Governing Law</h4>
            <p>These Terms are governed by the laws of Nigeria, without regard to conflict of law principles.</p>

            <h4>12. Changes to These Terms</h4>
            <p>We may update these Terms periodically. Continued use of the platform constitutes acceptance of the revised terms.</p>

            <h4>13. Contact Us</h4>
            <p>For questions about these Terms, contact us at:</p>
            <p>
              <i class="bi bi-envelope me-2"></i> {{site_settings('email') ?? 'legal@thegrowthboost.com.ng'}}<br>
              <i class="bi bi-telephone me-2"></i> {{site_settings('phone') ?? ''}}
            </p>
          </div>

          <div class="text-center mt-5">
            <a href="{{route('home')}}" class="i-btn btn--primary btn--lg capsuled">
              {{translate('Return to Home')}}
            </a>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

@include('frontend.partials.page_section')

@endsection
