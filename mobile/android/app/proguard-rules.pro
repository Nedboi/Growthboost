# GrowthBoost ProGuard rules
# Add project specific ProGuard rules here.
# You can control the set of applied configuration files using the
# proguardFiles setting in build.gradle.
#
# For more details, see
#   http://developer.android.com/guide/developing/tools/proguard.html

# React Native
-keep class com.facebook.react.** { *; }
-keep class com.facebook.hermes.** { *; }
-keep class com.facebook.soloader.** { *; }
-keep class com.facebook.react.modules.** { *; }

# WebView
-keep class com.github.lzyzsd.jsbridge.** { *; }

# Toast message
-keep class com.github.gzw999.toast.** { *; }

# NetInfo
-keep class com.facebook.react.modules.netinfo.** { *; }

# Share
-keep class com.github.yautils.** { *; }
