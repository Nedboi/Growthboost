# GrowthBoost Mobile — React Native Shell

A native React Native wrapper around the GrowthBoost Laravel PWA. Loads the web app in a WebView with a JS↔Native bridge for toasts, share, offline handling, and pull-to-refresh.

## Structure

```
mobile/
  App.js              # WebView shell + bridge
  config.js           # URL / feature flags (local vs production)
  index.js            # RN entry point
  package.json        # deps: react-native-webview, netinfo, share, toast, etc.
  metro.config.js
  android/            # Gradle + native Android
    build.gradle
    settings.gradle
    gradle.properties
    app/
      build.gradle
      src/main/AndroidManifest.xml
      src/main/res/values/{strings,colors,styles}.xml
      src/main/java/com/growthboost/{MainActivity,MainApplication,BackgroundTimerService}.java
  ios/                # Xcode + CocoaPods
    GrowthBoost/
      AppDelegate.{h,m}
      Info.plist
      main.m
    GrowthBoost.xcodeproj/project.pbxproj
    Podfile
  setup.sh            # one-shot dependency installer
```

## Configuration (`mobile/config.js`)

```js
export default {
  useLocal: true,   // false → production https://web.replenishworld.com.ng
  androidUrl: 'http://10.0.2.2/GrowthBoost/public',   // emulator → host
  iosUrl: 'http://localhost/GrowthBoost/public',      // simulator → host
  productionUrl: 'https://web.replenishworld.com.ng',
  ...
};
```

- **Android emulator**: XAMPP host is reachable at `10.0.2.2` (not `localhost`).
- **iOS simulator**: XAMPP host is `localhost`.
- **Device / production**: uses `https://web.replenishworld.com.ng`.

## Prerequisites

- Node.js ≥ 18
- Android Studio (SDK, emulator) for Android builds
- Xcode + CocoaPods for iOS builds (macOS)

## Setup

```bash
cd mobile
chmod +x setup.sh gradlew
./setup.sh            # npm install + (ios) pod install
```

## Run

```bash
npm start             # Metro bundler
npm run android       # Android emulator/device
npm run ios           # iOS simulator
```

## Native bridge (available to the web app)

The shell injects `window.GBNative` into the WebView:

| Method | Purpose |
|--------|---------|
| `GBNative.toast(level, title, message, duration)` | Native toast |
| `GBNative.share(url, title, message)` | Native share sheet |
| `GBNative.reload()` | Reload WebView |
| `GBNative.goBack()` | WebView back |
| `GBNative.alert(title, message)` | Native alert |
| `GBNative.ready()` | Auto-called on page load |

Send messages to native via `window.ReactNativeWebView.postMessage(JSON.stringify({type: 'gb.toast', ...}))`.

## Notes

- Status bar themed to match GrowthBoost primary color (`#7f56d9`).
- Offline banner shows via `@react-native-community/netinfo`; reconnect auto-reloads.
- Bottom-right floating refresh button (pull-to-refresh is handled by the WebView content via the PWA service worker).
- Deep links: `growthboost://` and `https://web.replenishworld.com.ng`.
- Permissions: internet, network state, notifications, microphone, camera, photo library, location.

## Icons

Generate app icons with [app-icon generator](https://github.com/boosoo/react-native-app-icon) or Xcode Asset Catalog, then point `Info.plist` `ASSETCATALOG_COMPILER_APPICON_NAME` and Android `ic_launcher` at them.
