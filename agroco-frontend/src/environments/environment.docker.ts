export const environment = {
  production: true,
  // En Docker, nginx sirve el frontend y reenvía /api al backend (mismo origen, sin CORS)
  apiUrl: ''
};
