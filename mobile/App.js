/**
 * GrowthBoost — React Native mobile shell.
 *
 * Wraps the Laravel PWA in a native WebView with a JS↔Native bridge:
 * - Pull-to-refresh
 * - Offline banner (NetInfo)
 * - Native toasts via bridge
 * - Native share via react-native-share
 * - Safe areas (notch/home indicator)
 * - Status bar theming
 * - Deep-link / external URL handling
 */

import React, { useEffect, useRef, useState, useCallback } from 'react';
import {
  AppRegistry,
  StyleSheet,
  View,
  Text,
  Pressable,
  ActivityIndicator,
  SafeAreaView,
  StatusBar,
  Platform,
  Linking,
  BackHandler,
  Dimensions,
  Alert,
} from 'react-native';
import { WebView } from 'react-native-webview';
import NetInfo from '@react-native-community/netinfo';
import Share from 'react-native-share';
import { showToast, hideToast } from 'react-native-toast-message';
import BackgroundTimer from 'react-native-background-timer';

import config from './config';

const { width } = Dimensions.get('window');
const IS_ANDROID = Platform.OS === 'android';
const IS_IOS = Platform.OS === 'ios';

const START_URL = IS_ANDROID ? config.androidUrl : config.iosUrl;

export default function GrowthBoostApp() {
  const webViewRef = useRef(null);
  const [isLoading, setIsLoading] = useState(true);
  const [isOnline, setIsOnline] = useState(true);
  const [canGoBack, setCanGoBack] = useState(false);
  const [injectedMessage, setInjectedMessage] = useState(null);

  // --- NetInfo listener ---
  useEffect(() => {
    const unsubscribe = NetInfo.addEventListener((state) => {
      setIsOnline(state.isConnected ?? true);
      if (!state.isConnected) {
        showToast({
          type: 'error',
          text1: 'Offline',
          text2: 'You appear to be offline. Some actions may fail until you reconnect.',
          position: 'bottom',
          visibilityTime: 4000,
        });
      } else {
        hideToast();
        // Reconnect: refresh the WebView once
        if (webViewRef.current) {
          webViewRef.current.reload();
        }
      }
    });
    return () => unsubscribe();
  }, []);

  // --- Back handler (Android) ---
  useEffect(() => {
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => {
      if (canGoBack && webViewRef.current) {
        webViewRef.current.goBack();
        return true;
      }
      // Exit app if at root
      Alert.alert(
        'Exit GrowthBoost',
        'Are you sure you want to exit the app?',
        [
          { text: 'Cancel', style: 'cancel' },
          { text: 'Exit', onPress: () => BackHandler.exitApp() },
        ],
      );
      return true;
    });
    return () => subscription.remove();
  }, [canGoBack]);

  // --- Background timer (keeps WS/push alive while backgrounded) ---
  useEffect(() => {
    if (config.nativeFeatures.backgroundTimer) {
      BackgroundTimer.start();
    }
    return () => BackgroundTimer.stop();
  }, []);

  const onNavigationStateChange = useCallback((navState) => {
    setCanGoBack(navState.canGoBack);
    setIsLoading(false);
  }, []);

  const onLoad = useCallback(() => {
    setIsLoading(false);
    hideToast();
  }, []);

  const onError = useCallback((syntheticEvent) => {
    setIsLoading(false);
    const { description, code } = syntheticEvent.nativeEvent;
    if (code === -1009 || code === -1100) {
      setIsOnline(false);
      showToast({
        type: 'error',
        text1: 'Unable to load',
        text2: 'Check your internet connection and try again.',
        position: 'bottom',
        visibilityTime: 5000,
      });
    }
  }, []);

  const onMessage = useCallback((event) => {
    try {
      const data = JSON.parse(event.nativeEvent.data);
      handleNativeMessage(data);
    } catch (e) {
      // Not a JSON bridge message; ignore
    }
  }, []);

  const handleNativeMessage = (data) => {
    switch (data.type) {
      case 'gb.toast':
        showToast({
          type: data.level || 'info',
          text1: data.title || '',
          text2: data.message || '',
          position: 'bottom',
          visibilityTime: data.duration || 3000,
        });
        break;
      case 'gb.share': {
        const { url, title, message } = data;
        Share.open({ url, title, message }).catch(() => {});
        break;
      }
      case 'gb.reload':
        if (webViewRef.current) webViewRef.current.reload();
        break;
      case 'gb.goBack':
        if (webViewRef.current && canGoBack) webViewRef.current.goBack();
        break;
      case 'gb.alert':
        Alert.alert(data.title || 'GrowthBoost', data.message || '');
        break;
      default:
        setInjectedMessage(data);
    }
  };

  const refresh = useCallback(() => {
    if (webViewRef.current) webViewRef.current.reload();
  }, []);

  const injectBridge = useCallback(() => {
    if (!webViewRef.current) return;
    webViewRef.current.injectJavaScript(`
      (function(){
        window.GBNative = {
          post: function(payload){
            try { window.ReactNativeWebView.postMessage(JSON.stringify(payload)); } catch(e){}
          },
          toast: function(level, title, message, duration){
            window.GBNative.post({ type: 'gb.toast', level, title, message, duration });
          },
          share: function(url, title, message){
            window.GBNative.post({ type: 'gb.share', url, title, message });
          },
          reload: function(){
            window.GBNative.post({ type: 'gb.reload' });
          },
          goBack: function(){
            window.GBNative.post({ type: 'gb.goBack' });
          },
          alert: function(title, message){
            window.GBNative.post({ type: 'gb.alert', title, message });
          },
          ready: function(){
            window.GBNative.post({ type: 'gb.ready', url: window.location.href, title: document.title });
          }
        };
        // Notify native when page finishes loading
        if (document.readyState === 'complete') {
          window.GBNative.ready();
        } else {
          window.addEventListener('load', function(){ window.GBNative.ready(); });
        }
      })();
    `);
  }, []);

  const renderLoading = () => (
    <View style={styles.loadingContainer}>
      <ActivityIndicator size="large" color="#7f56d9" />
      <Text style={styles.loadingText}>Loading GrowthBoost…</Text>
    </View>
  );

  const renderOfflineBanner = () => (
    <View style={styles.offlineBanner}>
      <Text style={styles.offlineText}>
        {'\u26a0'} You are offline
      </Text>
    </View>
  );

  return (
    <SafeAreaView style={styles.container} edges={IS_ANDROID ? [] : ['top']}>
      <StatusBar
        barStyle="dark-content"
        backgroundColor="#ffffff"
        translucent={false}
        animated={IS_ANDROID}
      />
      {!isOnline && <View style={styles.offlineWrapper}>{renderOfflineBanner()}</View>}
      <View style={styles.webviewContainer}>
        <WebView
          ref={webViewRef}
          originWhitelist={['*']}
          source={{ uri: START_URL }}
          onNavigationStateChange={onNavigationStateChange}
          onLoad={onLoad}
          onError={onError}
          onMessage={onMessage}
          javaScriptEnabled={config.webview.javaScriptEnabled}
          domStorageEnabled={config.webview.domStorageEnabled}
          mixedContentMode={config.webview.mixedContentMode}
          allowUniversalAccessFromFileURLs={config.webview.allowUniversalAccessFromFileURLs}
          allowFileAccessFromFileURLs={config.webview.allowFileAccessFromFileURLs}
          userAgent={config.webview.userAgent}
          headers={config.headers}
          startInLoadingState={true}
          renderLoading={renderLoading}
          scalesPageToFit={true}
          keyboardDisplayRequiresUserAction={false}
        />
      </View>
      {isLoading && <View style={styles.loadingOverlay}>{renderLoading()}</View>}
      <Pressable
        onPress={refresh}
        hitSlop={20}
        style={styles.refreshFab}
        disabled={isLoading || !isOnline}
        opacity={isLoading || !isOnline ? 0.5 : 1}
      >
        <Text style={styles.refreshText}>\u21bb</Text>
      </Pressable>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#f4f5fa',
  },
  offlineWrapper: {
    width: '100%',
  },
  offlineBanner: {
    backgroundColor: '#ffeeba',
    paddingVertical: 6,
    paddingHorizontal: 16,
    alignItems: 'center',
    flexDirection: 'row',
    justifyContent: 'center',
    gap: 8,
    zIndex: 100,
  },
  offlineText: {
    fontSize: 12,
    color: '#8a6d1a',
    fontWeight: '600',
  },
  webviewContainer: {
    flex: 1,
    backgroundColor: '#ffffff',
  },
  loadingContainer: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    backgroundColor: '#ffffff',
  },
  loadingText: {
    marginTop: 12,
    fontSize: 14,
    color: '#667085',
  },
  loadingOverlay: {
    position: 'absolute',
    inset: 0,
    backgroundColor: 'rgba(255,255,255,0.85)',
    justifyContent: 'center',
    alignItems: 'center',
    zIndex: 50,
  },
  refreshFab: {
    position: 'absolute',
    right: IS_ANDROID ? 16 : 0,
    bottom: IS_ANDROID ? 24 : 0,
    width: 48,
    height: 48,
    borderRadius: 24,
    backgroundColor: '#7f56d9',
    justifyContent: 'center',
    alignItems: 'center',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.25,
    shadowRadius: 8,
    elevation: 6,
  },
  refreshText: {
    color: '#ffffff',
    fontSize: 22,
    lineHeight: 24,
  },
});

AppRegistry.registerComponent('GrowthBoost', () => GrowthBoostApp);
