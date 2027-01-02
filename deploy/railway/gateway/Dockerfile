# GEF staging public reverse proxy. Only this service receives a Railway domain.
FROM caddy:2.10-alpine
COPY Caddyfile /etc/caddy/Caddyfile
ENV PORT=8080
EXPOSE 8080
CMD ["caddy", "run", "--config", "/etc/caddy/Caddyfile", "--adapter", "caddyfile"]
