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

          <div class="row g-4">
            <!-- What data we collect -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-info-circle me-2"></i>{{translate('What Data We Collect')}}</h5>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('Account information (name, email, phone)')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('WhatsApp Business account connections (WABA ID, phone number ID)')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('WhatsApp message content and conversation history')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('AI-assisted response logs and generated content')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('Subscription and billing records')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-primary"></i> {{translate('Social media connected account data (Facebook, Instagram)')}}</li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- How we use data -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-arrow-repeat me-2"></i>{{translate('How We Use Your Data')}}</h5>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-check2 text-success"></i> {{translate('Operate and improve the GrowthBoost SaaS platform')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-success"></i> {{translate('Enable WhatsApp Business Cloud API messaging for your tenants')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-success"></i> {{translate('Generate AI-assisted responses to customer conversations')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-success"></i> {{translate('Authenticate users via Facebook Login and account registration')}}</li>
                    <li class="mb-2"><i class="bi bi-check2 text-success"></i> {{translate('Send service notifications and billing receipts')}}</li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- Storage and retention -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-database me-2"></i>{{translate('Storage and Retention')}}</h5>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-clock text-warning"></i> {{translate('Account data is retained while your subscription is active.')}}</li>
                    <li class="mb-2"><i class="bi bi-clock text-warning"></i> {{translate('WhatsApp message content is stored per WhatsApp Business Platform policy and your retention settings.')}}</li>
                    <li class="mb-2"><i class="bi bi-clock text-warning"></i> {{translate('AI-generated response logs are retained for quality improvement and audit purposes.')}}</li>
                    <li class="mb-2"><i class="bi bi-clock text-warning"></i> {{translate('Upon account deletion, personal data is anonymized or removed within 30 days.')}}</li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- AI-assisted responses -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-robot me-2"></i>{{translate('AI-Assisted Responses')}}</h5>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-info text-info"></i> {{translate('GrowthBoost uses AI to draft replies to WhatsApp customer messages.')}}</li>
                    <li class="mb-2"><i class="bi bi-info text-info"></i> {{translate('AI-generated drafts require human approval before sending (human-in-the-loop).')}}</li>
                    <li class="mb-2"><i class="bi bi-info text-info"></i> {{translate('You can disable AI responses at any time in WhatsApp settings.')}}</li>
                    <li class="mb-2"><i class="bi bi-info text-info"></i> {{translate('AI logs are deleted when the associated conversation data is deleted.')}}</li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- User rights -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-shield-check me-2"></i>{{translate('Your Rights')}}</h5>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-person-check text-success"></i> {{translate('Request access to your personal data at any time.')}}</li>
                    <li class="mb-2"><i class="bi bi-person-check text-success"></i> {{translate('Request correction of inaccurate data.')}}</li>
                    <li class="mb-2"><i class="bi bi-person-check text-success"></i> {{translate('Request deletion of your personal data (right to be forgotten).')}}</li>
                    <li class="mb-2"><i class="bi bi-person-check text-success"></i> {{translate('Withdraw consent for WhatsApp and AI processing.')}}</li>
                    <li class="mb-2"><i class="bi bi-person-check text-success"></i> {{translate('Export your data in a portable format.')}}</li>
                  </ul>
                </div>
              </div>
            </div>

            <!-- How to request deletion -->
            <div class="col-lg-6">
              <div class="card h-100 border-0 shadow-sm bg-light">
                <div class="card-body">
                  <h5 class="card-title"><i class="bi bi-trash me-2"></i>{{translate('How to Request Data Deletion')}}</h5>
                  <ol class="list-unstyled">
                    <li class="mb-3"><strong>{{translate('Step 1:')}} </strong>{{translate('Log in to your GrowthBoost account at https://thegrowthboost.com.ng/')}}</li>
                    <li class="mb-3"><strong>{{translate('Step 2:')}} </strong>{{translate('Go to Settings &gt; Account &gt; Delete Account, or contact support at the email below.')}}</li>
                    <li class="mb-3"><strong>{{translate('Step 3:')}} </strong>{{translate('Provide the email address or phone number associated with your account.')}}</li>
                    <li class="mb-3"><strong>{{translate('Step 4:')}} </strong>{{translate('Confirm the deletion request. Your data will be queued for removal within 30 days.')}}</li>
                  </ol>
                  <div class="mt-4 p-3 bg-white rounded border">
                    <h6>{{translate('Contact for Data Deletion Requests')}}:</h6>
                    <p class="mb-1"><i class="bi bi-envelope me-2"></i> {{site_settings('email') ?? 'support@thegrowthboost.com.ng'}}</p>
                    <p class="mb-0"><i class="bi bi-telephone me-2"></i> {{site_settings('phone') ?? ''}}</p>
                  </div>
                </div>
              </div>
            </div>

            <!-- WhatsApp specific -->
            <div class="col-lg-12">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body bg-light">
                  <h5 class="card-title"><i class="bi bi-whatsapp me-2"></i>{{translate('WhatsApp Business Data Deletion')}}</h5>
                  <p>{{translate('If you have connected a WhatsApp Business account through GrowthBoost:')}}</p>
                  <ul class="list-unstyled">
                    <li class="mb-2"><i class="bi bi-phone text-success"></i> {{translate('Disconnecting your WhatsApp number stops message syncing immediately.')}}</li>
                    <li class="mb-2"><i class="bi bi-phone text-success"></i> {{translate('Stored message history associated with your phone number ID will be removed upon account deletion.')}}</li>
                    <li class="mb-2"><i class="bi bi-phone text-success"></i> {{translate('Webhook subscriptions for your phone number are revoked when your account is deleted.')}}</li>
                  </ul>
                </div>
              </div>
            </div>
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
