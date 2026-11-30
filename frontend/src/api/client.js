import axios from 'axios';

const apiClient = axios.create({
  baseURL: 'http://localhost:8000/api',
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
  },
});

apiClient.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status;
    const requestUrl = error.config?.url || '';

    if (
      status === 401 &&
      !requestUrl.includes('/me') &&
      !requestUrl.includes('/login') &&
      !requestUrl.includes('/register')
    ) {
      window.location.href = '/login';
    }
    return Promise.reject(error);
  }
);

export default apiClient;