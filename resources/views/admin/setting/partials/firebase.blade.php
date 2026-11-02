<form  class="settingsForm" enctype="multipart/form-data">
    @csrf
    <div class="i-card-md">
        <div class="card--header">
            <h4 class="card-title">
                {{  Arr::get($tab,'title') }}
            </h4>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_api_key">
                            {{translate("Firebase API Key")}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_api_key]" id="firebase_api_key"  value="{{is_demo() ? '@@@' : site_settings('firebase_api_key')}}"  placeholder='{{translate("Firebase API Key")}}'>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_auth_domain">
                            {{translate('Firebase Auth Domain')}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_auth_domain]" id="firebase_auth_domain"  value="{{is_demo() ? '@@@' : site_settings('firebase_auth_domain')}}" placeholder='{{translate("Firebase Auth Domain")}}'>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_database_url">
                            {{translate('Firebase Database URL')}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_database_url]" id="firebase_database_url"  value="{{is_demo() ? '@@@' : site_settings('firebase_database_url')}}" placeholder='{{translate("Firebase Database URL")}}'>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_project_id">
                            {{translate('Firebase Project ID')}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_project_id]" id="firebase_project_id"  value="{{is_demo() ? '@@@' : site_settings('firebase_project_id')}}" placeholder='{{translate("Firebase Project ID")}}'>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_storage_bucket">
                            {{translate('Firebase Storage Bucket')}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_storage_bucket]" id="firebase_storage_bucket"  value="{{is_demo() ? '@@@' : site_settings('firebase_storage_bucket')}}" placeholder='{{translate("Firebase Storage Bucket")}}'>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="form-inner">
                        <label for="firebase_messaging_sender_id">
                            {{translate('Firebase Messaging Sender ID')}} <small class="text-danger" >({{translate("optional")}})</small>
                        </label>
                        <input type="text" name="site_settings[firebase_messaging_sender_id]" id="firebase_messaging_sender_id"  value="{{is_demo() ? '@@@' : site_settings('firebase_messaging_sender_id')}}" placeholder='{{translate("Firebase Messaging Sender ID")}}'>
                    </div>
                </div>
                <div class="col-12 ">
                    <button type="submit" class="i-btn ai-btn btn--md btn--primary" data-anim="ripple">
                        {{translate("Save Firebase Settings")}}
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>