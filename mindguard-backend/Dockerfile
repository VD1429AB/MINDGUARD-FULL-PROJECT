# Use official PHP 8.1 CLI image
FROM php:8.1-cli

# Install required PHP extensions
RUN docker-php-ext-install pdo pdo_mysql

# Set working directory
WORKDIR /app

# Copy application files
COPY . .

# Set default port
ENV PORT=8080

# Start using PHP script that handles PORT properly
CMD ["php", "start.php"]