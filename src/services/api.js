import axios from 'axios';

const API_URL = import.meta.env.PROD
    ? '/api'
    : 'http://localhost:8000/api';

const api = axios.create({
    baseURL: API_URL,
    // Content-Type is handled automatically by axios (json for objects, multipart for FormData)
});

api.interceptors.request.use(
    (config) => {
        const token = localStorage.getItem('classflow_token');
        if (token) config.headers.Authorization = `Bearer ${token}`;
        return config;
    },
    (error) => Promise.reject(error)
);

api.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            localStorage.removeItem('classflow_token');
            localStorage.removeItem('classflow_user');
            window.location.href = '/';
        }
        return Promise.reject(error);
    }
);

// Auth APIs
export const authAPI = {
    login: (email, password, role) => api.post('/auth/login', { email, password, role }),
    logout: () => api.post('/auth/logout'),
    getCurrentUser: () => api.get('/auth/me'),
};

// Student APIs
export const studentAPI = {
    getAll: () => api.get('/students'),
    getById: (id) => api.get(`/students/${id}`),
    create: (data) => api.post('/students', data),
    update: (id, data) => api.put(`/students/${id}`, data),
    delete: (id) => api.delete(`/students/${id}`),
};

// Teacher APIs
export const teacherAPI = {
    getAll: () => api.get('/teachers'),
    getById: (id) => api.get(`/teachers/${id}`),
    create: (data) => api.post('/teachers', data),
    update: (id, data) => api.put(`/teachers/${id}`, data),
    delete: (id) => api.delete(`/teachers/${id}`),
};

// Announcement APIs
export const announcementAPI = {
    getAll: () => api.get('/announcements'),
    getById: (id) => api.get(`/announcements/${id}`),
    create: (data) => api.post('/announcements', data),
    update: (id, data) => api.put(`/announcements/${id}`, data),
    delete: (id) => api.delete(`/announcements/${id}`),
};

// Material APIs
export const materialAPI = {
    getAll: () => api.get('/materials'),
    getBySemester: (semester) => api.get(`/materials?semester=${semester}`),
    create: (data) => api.post('/materials', data),
    delete: (id) => api.delete(`/materials/${id}`),
};

// Assignment APIs
export const assignmentAPI = {
    getAll: () => api.get('/assignments'),
    getBySemester: (semester) => api.get(`/assignments?semester=${semester}`),
    getById: (id) => api.get(`/assignments/${id}`),
    create: (data) => api.post('/assignments', data),
    update: (id, data) => api.post(`/assignments/${id}/update`, data),
    delete: (id) => api.delete(`/assignments/${id}`),
    getSubmissions: (id) => api.get(`/assignments/${id}/submissions`),
    submit: (id, data) => api.post(`/assignments/${id}/submit`, data),
    grade: (submissionId, data) => api.put(`/assignments/submissions/${submissionId}/grade`, data),
    gradeStudent: (assignmentId, data) => api.post(`/assignments/${assignmentId}/grade-student`, data),
    getMySubmissions: () => api.get('/assignments/my-submissions'),
};

// Quiz APIs
export const quizAPI = {
    getAll: () => api.get('/quizzes'),
    getBySemester: (semester) => api.get(`/quizzes?semester=${semester}`),
    getById: (id) => api.get(`/quizzes/${id}`),
    create: (data) => api.post('/quizzes', data),
    update: (id, data) => api.put(`/quizzes/${id}`, data),
    delete: (id) => api.delete(`/quizzes/${id}`),
    getQuestions: (id) => api.get(`/quizzes/${id}/questions`),
    addQuestion: (id, data) => api.post(`/quizzes/${id}/questions`, data),
    updateQuestion: (id, qid, data) => api.put(`/quizzes/${id}/questions/${qid}`, data),
    deleteQuestion: (id, qid) => api.delete(`/quizzes/${id}/questions/${qid}`),
    getGuidelines: (id) => api.get(`/quizzes/${id}/guidelines`),
    startAttempt: (id, data) => api.post(`/quizzes/${id}/start`, data),
    saveDraft: (id, data) => api.post(`/quizzes/${id}/save`, data),
    submitAttempt: (id, data) => api.post(`/quizzes/${id}/attempt`, data),
    getResult: (id) => api.get(`/quizzes/${id}/result`),
    getMyAttempts: () => api.get('/student/quiz-attempts'),
    generateWithAi: (formData, onUploadProgress) =>
        api.post('/quizzes/ai/generate', formData, onUploadProgress ? { onUploadProgress } : undefined),
    regenerateAiQuestion: (quizId, questionId) => api.post(`/quizzes/${quizId}/ai/regenerate-question/${questionId}`),
    publishDraft: (id, data = {}) => api.post(`/quizzes/${id}/publish`, data),
    downloadAiPdf: (id) => api.get(`/quizzes/${id}/pdf`, { responseType: 'blob' }),
};

// Schedule APIs
export const scheduleAPI = {
    getAll: () => api.get('/schedules'),
    getBySemester: (semester) => api.get(`/schedules?semester=${semester}`),
    create: (data) => api.post('/schedules', data),
    delete: (id) => api.delete(`/schedules/${id}`),
};

// Feedback APIs
export const feedbackAPI = {
    getAll: () => api.get('/feedback'),
    create: (data) => api.post('/feedback', data),
    respond: (id, response) => api.put(`/feedback/${id}/respond`, { response }),
};

// Startup Idea APIs
export const startupAPI = {
    getAll: () => api.get('/startups'),
    create: (data) => api.post('/startups', data),
    review: (id, status, feedback) => api.put(`/startups/${id}/review`, { status, feedback }),
};

// Notification APIs
export const notificationAPI = {
    getAll: () => api.get('/notifications'),
    getUnreadCount: () => api.get('/notifications/unread-count'),
    markAsRead: (id) => api.put(`/notifications/${id}/read`),
    markAllAsRead: () => api.put('/notifications/mark-all-read'),
    delete: (id) => api.delete(`/notifications/${id}`),
};

// Profile APIs
export const profileAPI = {
    updateProfile: (data) => api.put('/profile/update', data),
    changePassword: (data) => api.put('/profile/change-password', data),
};

// Coding Practice APIs
export const codingPracticeAPI = {
    getAll: () => api.get('/coding-questions'),
    create: (data) => api.post('/coding-questions', data),
    update: (id, data) => api.put(`/coding-questions/${id}`, data),
    delete: (id) => api.delete(`/coding-questions/${id}`),
    getSubmissions: (id) => api.get(`/coding-questions/${id}/submissions`),
    submit: (id, data) => api.post(`/coding-questions/${id}/submit`, data),
    getMySubmissions: () => api.get('/coding-questions/my-submissions'),
    
    // HackerRank-style additions
    getTestCases: (id) => api.get(`/coding-questions/${id}/testcases`),
    addTestCase: (id, data) => api.post(`/coding-questions/${id}/testcases`, data),
    deleteTestCase: (tc_id) => api.delete(`/coding-questions/testcases/${tc_id}`),
    runSample: (id, data) => api.post(`/coding-questions/${id}/run-sample`, data),
};

// SQL Practice APIs
export const sqlPracticeAPI = {
    getSets: () => api.get('/sql-practice/sets'),
    getSet: (id) => api.get(`/sql-practice/sets/${id}`),
    generateFromPdf: (formData) => api.post('/sql-practice/sets/generate', formData),
    generateFromTopic: (data) => api.post('/sql-practice/sets/generate-topic', data),
    updateSet: (id, data) => api.put(`/sql-practice/sets/${id}`, data),
    deleteSet: (id) => api.delete(`/sql-practice/sets/${id}`),
    downloadPdf: (id) => api.get(`/sql-practice/sets/${id}/pdf`, { responseType: 'blob' }),
    regenerateSet: (id, data = {}) => api.post(`/sql-practice/sets/${id}/regenerate`, data),
    publishSet: (id) => api.post(`/sql-practice/sets/${id}/publish`),
    addQuestion: (setId, data) => api.post(`/sql-practice/sets/${setId}/questions`, data),
    updateQuestion: (setId, questionId, data) => api.put(`/sql-practice/sets/${setId}/questions/${questionId}`, data),
    deleteQuestion: (setId, questionId) => api.delete(`/sql-practice/sets/${setId}/questions/${questionId}`),
    regenerateQuestion: (setId, questionId) => api.post(`/sql-practice/sets/${setId}/questions/${questionId}/regenerate`),
    getSetAttempts: (setId) => api.get(`/sql-practice/sets/${setId}/attempts`),
    startOrResumeAttempt: (setId) => api.post(`/sql-practice/sets/${setId}/attempt/start`),
    openQuestion: (attemptId, questionId) => api.post(`/sql-practice/attempts/${attemptId}/question/${questionId}/open`),
    saveQuestionAnswer: (attemptId, questionId, data) => api.post(`/sql-practice/attempts/${attemptId}/question/${questionId}/save`, data),
    runQuestionSample: (attemptId, questionId, data) => api.post(`/sql-practice/attempts/${attemptId}/question/${questionId}/run`, data),
    submitQuestion: (attemptId, questionId, data) => api.post(`/sql-practice/attempts/${attemptId}/question/${questionId}/submit`, data),
    submitAttempt: (attemptId, data) => api.post(`/sql-practice/attempts/${attemptId}/submit`, data),
    getAttemptResults: (attemptId) => api.get(`/sql-practice/attempts/${attemptId}/results`),
    getMyAttempts: () => api.get('/sql-practice/my-attempts'),
};

// 3D Learning APIs (Independent Module)
export const learning3dAPI = {
    getLessons: () => api.get('/3d-learning/lessons'),
    getAssignableStudents: () => api.get('/3d-learning/students'),
    getLesson: (id) => api.get(`/3d-learning/lessons/${id}`),
    generateFromPhotos: (formData) => api.post('/3d-learning/lessons/generate', formData),
    createFromUploadedModel: (formData) => api.post('/3d-learning/lessons/upload-model-lesson', formData),
    createFromSketchfab: (data) => api.post('/3d-learning/lessons/from-sketchfab', data),
    searchSketchfabPublic: (data) => api.post('/3d-learning/sketchfab/search', data),
    confirmAndRegenerate: (id, data) => api.post(`/3d-learning/lessons/${id}/confirm-regenerate`, data),
    updateLesson: (id, data) => api.put(`/3d-learning/lessons/${id}`, data),
    uploadCustomModel: (id, formData) => api.post(`/3d-learning/lessons/${id}/upload-model`, formData),
    searchSketchfab: (id, data = {}) => api.post(`/3d-learning/lessons/${id}/sketchfab/search`, data),
    importSketchfab: (id, data) => api.post(`/3d-learning/lessons/${id}/import-sketchfab`, data),
    rollbackAsset: (id, data) => api.post(`/3d-learning/lessons/${id}/assets/rollback`, data),
    getSketchfabStatus: () => api.get('/3d-learning/sketchfab/status'),
    getSketchfabAuthUrl: () => api.get('/3d-learning/sketchfab/auth-url'),
    saveSketchfabToken: (data) => api.post('/3d-learning/sketchfab/token', data),
    disconnectSketchfab: () => api.post('/3d-learning/sketchfab/disconnect'),
    publishLesson: (id, data) => api.post(`/3d-learning/lessons/${id}/publish`, data),
    deleteLesson: (id) => api.delete(`/3d-learning/lessons/${id}`),
    getProgressReport: (id) => api.get(`/3d-learning/lessons/${id}/progress`),
    recordProgress: (id, data) => api.post(`/3d-learning/lessons/${id}/progress`, data),
    fetchProtectedAssetBlobUrl: async (lessonId, assetId) => {
        const res = await api.get(`/3d-learning/lessons/${lessonId}/assets/${assetId}`, {
            responseType: 'blob',
        });
        return URL.createObjectURL(res.data);
    },
};

export default api;
