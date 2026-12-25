#!/bin/sh
# Installe l'APK sur le simulateur, le lance deux fois et échoue en cas de plantage.
set -e
adb install -r android/app/build/outputs/apk/debug/app-debug.apk
adb logcat -c
for i in 1 2; do
  adb shell am start -W -n com.jawladev.nadi/com.google.androidbrowserhelper.trusted.LauncherActivity
  sleep 20
done
adb logcat -d -b crash > plantages.txt
if grep -q "com.jawladev.nadi" plantages.txt; then cat plantages.txt; echo "::error::l'application a planté"; exit 1; fi
adb shell pm list packages | grep -q com.jawladev.nadi
echo "Lancement réussi, aucun plantage."
