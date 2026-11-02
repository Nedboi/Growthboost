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

            <h4>1. Introduction</h4>
            <p>This Privacy Policy explains how GrowthBoost by Replenish Tech ("we," "us," or "our") collects, uses, stores, and protects your personal data when you use our SaaS platform at https://thegrowthboost.com.ng (the "Site") and our integrated WhatsApp Business Cloud API services.</p>

            <h4>2. Data We Collect</h4>
            <ul>
              <li><strong>Account information:</strong> name, email address, phone number, and company details when you register or log in via Facebook Login.</li>
              <li><strong>WhatsApp Business data:</strong> WhatsApp Business Account (WABA) ID, phone number ID, access tokens, and message content when you connect your WhatsApp Business account through GrowthBoost.</li>
              <li><strong>Conversation data:</strong> inbound and outbound WhatsApp messages, message status, and customer phone numbers processed through our platform.</li>
              <li><strong>AI-assisted response data:</strong> AI-generated message drafts and conversation threads processed by our AI workforce.</li>
              <li><strong>Usage and analytics:</strong> platform usage, feature interaction, and performance data to improve service quality.</li>
              <li><strong>Billing and subscription:</strong> payment records, plan details, and transaction history.</li>
            </ul>

            <h4>3. How We Use Your Data</h4>
            <ul>
              <li>To operate, maintain, and improve the GrowthBoost SaaS platform.</li>
              <li>To enable WhatsApp Business Cloud API messaging for your connected phone numbers.</li>
              <li>To generate AI-assisted response drafts for customer conversations.</li>
              <li>To authenticate users via Facebook Login and manage account registration.</li>
              <li>To send service notifications, billing receipts, and security alerts.</li>
            </ul>

            <h4>4. WhatsApp Business Data Processing</h4>
            <p>When you connect your WhatsApp Business account, GrowthBoost acts as a data processor on your behalf. We store message content, customer phone numbers, and metadata necessary to deliver and sync WhatsApp conversations. You remain the data controller for your end-customer conversations. You may disconnect your WhatsApp number at any time, which stops message syncing immediately.</p>

            <h4>5. AI-Assisted Responses</h4>
            <p>GrowthBoost uses third-party AI models to generate response drafts for WhatsApp messages. All AI-generated drafts require human review and approval before being sent (human-in-the-loop). AI processing logs are retained for quality improvement and audit purposes and are deleted when associated conversation data is deleted.</p>

            <h4>6. Data Sharing and Disclosure</h4>
            <ul>
              <li><strong>Meta (WhatsApp Business Platform):</strong> We share necessary data with Meta to operate WhatsApp Cloud API features.</li>
              <li><strong>Service providers:</strong> We may use trusted third-party providers for hosting, AI processing, email delivery, and analytics.</li>
              <li><strong>Legal compliance:</strong> We may disclose data when required by law, regulation, or legal process.</li>
            </ul>

            <h4>7. Data Storage and Retention</h4>
            <ul>
              <li>Account data is retained while your subscription is active.</li>
              <li>WhatsApp message content is stored per WhatsApp Business Platform policy and your retention settings.</li>
              <li>AI-generated response logs are retained for quality improvement.</li>
              <li>Upon account deletion, personal data is anonymized or removed within 30 days.</li>
            </ul>

            <h4>8. Your Rights</h4>
            <p>You may request access to, correction of, deletion of, or export of your personal data at any time by contacting us at the email below or using the Data Deletion page at https://thegrowthboost.com.ng/datadeletion.</p>

            <h4>9. Cookies and Tracking</h4>
            <p>Our site uses cookies and similar technologies for authentication, session management, analytics, and fraud prevention. You may manage cookie preferences through your browser settings.</p>

            <h4>10. International Data Transfers</h4>
            <p>Data may be processed in countries outside your jurisdiction, including through Meta's WhatsApp Business Platform and third-party AI providers. We implement appropriate safeguards for such transfers.</p>

            <h4>11. Children's Privacy</h4>
            <p>Our services are not intended for children under 16. We do not knowingly collect personal data from children.</p>

            <h4>12. Changes to This Policy</h4>
            <p>We may update this Privacy Policy periodically. Changes will be posted on this page with a revised "Last updated" date.</p>

            <h4>13. Contact Us</h4>
            <p>For questions about this Privacy Policy or to exercise your data rights, contact us at:</p>
            <p>
              <i class="bi bi-envelope me-2"></i> {{site_settings('email') ?? 'privacy@thegrowthboost.com.ng'}}<br>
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
