import React from 'react';
import { createRoot } from 'react-dom/client';
import RepositoryMembers from '../../../resources/js/components/RepositoryMembers';
import '../../../resources/css/app.css';
createRoot(document.getElementById('root')!).render(<RepositoryMembers repositoryId="11111111-1111-4111-8111-111111111111" />);
