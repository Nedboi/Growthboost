<header class="gb-header">
    @php
        $user = auth_user('web');
        $notifications = \App\Models\Notification::where('notificationable_type','App\Models\User')
                                            ->where("notificationable_id",$user->id)
                                            ->unread()
                                            ->latest()
                                            ->take(8)
                                            ->get();
        $notificationCount = $notifications->count();
    @endphp

    <div class="gb-header-container">
        <button class="gb-menu-btn sidebar-trigger d-xl-none d-flex">
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="gb-logo">
            <a href="{{route('user.home')}}">
                @if(file_exists(public_path('assets/images/logo/gb-logo.png')))
                    <img src="{{asset('assets/images/logo/gb-logo.png')}}" alt="GrowthBoost AI" />
                @else
                    <img src="data:image/svg+xml;base64,{{base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 50"><rect width="200" height="50" fill="#6f42c1"/><text x="10" y="35" font-family="Arial" font-size="18" font-weight="bold" fill="white">GrowthBoost<span style="font-size:14">AI</span></text></svg>')}}" alt="GrowthBoost AI" style="max-width:180px;height:auto;" />
                @endif
            </a>
        </div>

        <div class="gb-header-actions">
            <div class="gb-nav-item">
                <a target="_blank" data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="{{translate('Browse Frontend')}}" href="{{route('home')}}">
                    <i class="bi bi-globe-americas"></i>
                </a>
            </div>

            <div class="gb-nav-item gb-notifications">
                <div class="dropdown">
                    <a class="dropdown-toggle gb-noti-btn" href="javascript:void(0)" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-bell"></i>
                        @if($notificationCount > 0)
                            <span class="gb-noti-count">{{$notificationCount}}</span>
                        @endif
                    </a>
                    <div class="dropdown-menu dropdown-menu-end gb-noti-dropdown">
                        <div class="gb-noti-header">
                            <h6>{{translate("Notifications")}}</h6>
                            @if($notificationCount > 0)
                                <span class="gb-badge gb-badge-danger">{{$notificationCount}} {{translate('New')}}</span>
                            @endif
                        </div>
                        <ul class="gb-noti-list" data-simplebar>
                            @forelse($notifications as $notification)
                                <li class="gb-noti-item">
                                    <a href="{{$notification->url}}" class="gb-noti-link" data-id="{{$notification->id}}">
                                        <div class="gb-noti-avatar">
                                            <img src="{{imageURL(@$user->file,'profile,user',true) }}" alt="avatar" />
                                        </div>
                                        <div class="gb-noti-content">
                                            <h6>{{$user->name}} <small>{{diff_for_humans($notification->created_at)}}</small></h6>
                                            <p>{{ limit_words(strip_tags($notification->message),50) }}</p>
                                        </div>
                                    </a>
                                </li>
                            @empty
                                <li class="gb-noti-empty">
                                    <p class="text-danger">{{translate("Nothing Found !!")}}</p>
                                </li>
                            @endforelse
                        </ul>
                        @if($notifications->count() > 0)
                            <div class="gb-noti-footer">
                                <a href='{{route("user.notification")}}' class="gb-btn gb-btn-sm">
                                    {{translate("View All")}}
                                </a>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="gb-nav-item gb-profile">
                <div class="dropdown">
                    <a class="dropdown-toggle gb-profile-btn" href="javascript:void(0)" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <img src="{{imageURL(@$user->file,'profile,user',true) }}" alt="profile" class="gb-profile-img" />
                    </a>
                    <div class="dropdown-menu dropdown-menu-end gb-profile-dropdown">
                        <div class="gb-profile-header">
                            <h6>{{translate("Welcome")}}, <span class="gb-user-name">{{$user->name}}</span>!</h6>
                            <div class="gb-balance gb-balance-md">
                                <span class="gb-balance-label">{{translate("Balance")}}</span>
                                <span class="gb-balance-amount">{{num_format(number:$user->balance,calC:true)}}</span>
                            </div>
                        </div>
                        <ul class="gb-profile-menu">
                            <li>
                                <a href="{{route('user.profile')}}" class="dropdown-item">
                                    <i class="bi bi-person"></i> {{translate("My Account")}}
                                </a>
                            </li>
                            <li>
                                <a href="{{route('user.deposit.create')}}" class="dropdown-item">
                                    <i class="bi bi-wallet"></i> {{translate("Deposit")}}
                                </a>
                            </li>
                            <li>
                                <a href="{{route('user.withdraw.create')}}" class="dropdown-item">
                                    <i class="bi bi-layer-backward"></i> {{translate("Withdraw")}}
                                </a>
                            </li>
                            <li>
                                <a href="{{route('user.logout')}}" class="dropdown-item">
                                    <i class="bi bi-box-arrow-left"></i> {{translate('Logout')}}
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

@include('user.partials.sidebar')
