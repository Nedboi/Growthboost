/**
 * GrowthBoost mobile shell configuration.
 * Switch between LOCAL (XAMPP emulator) and PRODUCTION (web.replenishworld.com.ng).
 */

const APP_NAME = 'GrowthBoost';
const APP_DISPLAY_NAME = 'GrowthBoost AI';
const PACKAGE_ID = 'com.growthboost.app';

// Local XAMPP on dev machine: Android emulator reaches host via 10.0.2.2
// iOS simulator reaches host via localhost
const LOCAL_ANDROID_URL = 'http://10.0.2.2/GrowthBoost/public';
const LOCAL_IOS_URL = 'http://localhost/GrowthBoost/public';
const PRODUCTION_URL = 'https://web.replenishworld.com.ng';

// Set to false to use the production URL
const USE_LOCAL = true;

export default {
  appName: APP_NAME,
  displayName: APP_DISPLAY_NAME,
  packageId: PACKAGE_ID,
  useLocal: USE_LOCAL,
  baseUrl: USE_LOCAL
    ? (typeof Platform !== 'undefined' && Platform.OS === 'android'
        ? LOCAL_ANDROID_URL
        : LOCAL_IOS_URL)
    : PRODUCTION_URL,
  androidUrl: USE_LOCAL ? LOCAL_ANDROID_URL : PRODUCTION_URL,
  iosUrl: USE_LOCAL ? LOCAL_IOS_URL : PRODUCTION_URL,
  productionUrl: PRODUCTION_URL,
  webview: {
    domStorageEnabled: true,
    javaScriptEnabled: true,
    mixedContentMode: 'always',
    allowUniversalAccessFromFileURLs: false,
    allowFileAccessFromFileURLs: false,
    userAgent: 'GrowthBoostMobile/1.0 (React Native WebView)',
  },
  headers: {
    'X-Requested-With': 'com.growthboost.app',
    'X-MB-Platform': 'mobile',
    'X-MB-Version': '1.0.0',
  },
  nativeFeatures: {
    share: true,
    toast: true,
    netInfo: true,
    backgroundTimer: true,
  },
};
