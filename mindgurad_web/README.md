# MindGuard Web

This is a static web client for the existing MindGuard PHP API and MySQL database.
Admin users can view the company overview, searchable/filterable user list, user assessment history and details, stress alerts, and weekly analytics; regular users can register, view their dashboard and stress history, complete assessments, edit their profile, and play the mobile app's three meditation tracks. The meditation player supports seeking, 15-second skip controls, previous/next, and autoplay.

A high-stress assessment starts a 20-second emergency-call countdown when an emergency contact is configured. Users can call immediately, cancel the automatic call, or record and send a custom voice message. Browser recordings use the existing backend voice-emergency endpoint; the backend accepts supported audio formats including WebM and M4A. Microphone access requires browser permission and a secure context such as localhost or HTTPS.

## Run locally

1. Start XAMPP Apache and MySQL.
2. Ensure the MindGuard backend is available at `http://localhost/mindguard-backend/`.
3. From this folder, run:

   ```powershell
   python -m http.server 8080
   ```

4. Open `http://localhost:8080`.

The web app uses only the existing backend endpoints and never writes SQL directly. Use the same registered account as the Android app. Do not edit the Android app or database schema.
