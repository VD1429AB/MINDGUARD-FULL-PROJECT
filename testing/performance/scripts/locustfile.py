"""Locust load testing script for MindGuard PHP Backend & Web."""
from locust import HttpUser, task, between

class MindGuardUser(HttpUser):
    wait_time = between(1, 3)

    @task(3)
    def health_check(self):
        self.client.get("/health", name="GET /health")

    @task(1)
    def unauthenticated_profile_check(self):
        with self.client.get("/profile", catch_response=True, name="GET /profile (unauth)") as resp:
            if resp.status_code in (401, 403):
                resp.success()
