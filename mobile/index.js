/**
 * GrowthBoost React Native entry point.
 * Registers the main component rendered by the native shell.
 */

import { AppRegistry } from 'react-native';
import App from './App';
import { name as appName } from './package.json';

AppRegistry.registerComponent(appName, () => App);
