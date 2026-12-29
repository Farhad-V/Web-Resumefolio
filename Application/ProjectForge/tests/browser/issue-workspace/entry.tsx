import React from 'react';
import { createRoot } from 'react-dom/client';
import RepositoryIssues from '../../../resources/js/components/RepositoryIssues';
import '../../../resources/css/app.css';
createRoot(document.getElementById('root')!).render(<RepositoryIssues repositoryId="11111111-1111-4111-8111-111111111111" canWrite={new URLSearchParams(location.search).get('reader') !== '1'} view="kanban"/>);
