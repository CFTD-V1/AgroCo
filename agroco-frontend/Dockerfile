# Frontend AgroCo: compila Angular y lo sirve con nginx (que además hace de proxy a la API)
FROM node:20-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npx ng build --configuration docker

FROM nginx:1.27-alpine
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist/agroco-frontend/browser /usr/share/nginx/html
EXPOSE 80
