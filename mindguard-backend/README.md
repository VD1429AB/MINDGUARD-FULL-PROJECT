# MindGuard Backend - Organized Structure

## 📁 Directory Structure

```
mindguard-backend/
├── config/                 # Configuration files
│   ├── app.php            # Application configuration
│   └── database.php       # Database configuration
├── controllers/           # Request handlers (MVC Controllers)
│   ├── AdminController.php
│   ├── AdminDashboardController.php
│   ├── AuthController.php
│   ├── LoginController.php
│   ├── ProfileController.php
│   ├── RegisterController.php
│   └── UserController.php
├── models/               # Data models (MVC Models)
│   ├── Admin.php
│   └── User.php
├── routes/               # API routing (MVC Routes)
│   ├── api.php
│   └── api_endpoints.php
├── utils/                # Utility functions and helpers
│   ├── Env.php
│   ├── HealthCheck.php
│   ├── JWT.php
│   └── Response.php
├── .env                  # Environment variables
├── .env.example          # Environment template
├── composer.json         # PHP dependencies
├── Dockerfile           # Docker configuration
├── index.php            # Main entry point & router
├── nixpacks.toml        # Railway deployment config
├── railway.json         # Railway configuration
└── start.php            # Application startup
```

## 🚀 API Endpoints

- `GET /health` - Health check
- `POST /register` - User registration
- `POST /login` - User/Admin login
- `GET /profile` - Get user profile (requires token)
- `PUT /profile` - Update user profile (requires token)
- `GET /admin-dashboard` - Admin dashboard (requires admin token)
- `GET /user/{id}` - Get user by ID
- `GET /api` - API endpoints

## 🔧 Deployment

This backend is deployed on Railway at:
`https://mindguard-backend-production.up.railway.app/`

## 📝 Notes

- All files are organized following MVC (Model-View-Controller) pattern
- Environment variables are loaded automatically via `index.php`
- JWT authentication is handled in utils
- Database connections use Railway MySQL environment variables