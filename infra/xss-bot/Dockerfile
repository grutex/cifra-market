FROM mcr.microsoft.com/playwright:v1.58.2-noble
WORKDIR /bot
COPY infra/xss-bot/package*.json ./
RUN npm ci --omit=dev
COPY infra/xss-bot/*.cjs ./
USER pwuser
CMD ["node", "server.cjs"]
